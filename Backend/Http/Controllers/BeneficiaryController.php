<?php

namespace App\Http\Controllers;

use App\Models\ActivityAttendance;
use App\Models\AssistanceTransaction;
use App\Models\Beneficiary;
use App\Models\BeneficiaryApplication;
use App\Models\ProgramActivity;
use App\Models\User;
use App\Services\AccountNotificationService;
use App\Services\ApplicationEnrollment;
use App\Services\BeneficiaryProfilePhoto;
use App\Support\NfcCardUid;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Ang main registry controller — browse, search, show, at record actions.
 *
 * Paano: bawat operation, may Gate::authorize at scoped query; 'yung policy ang bouncer.
 */
class BeneficiaryController extends Controller
{
    private const CASEWORKER_ERROR = 'Choose an approved caseworker with a verified email, or leave Unassigned.';

    public function index(Request $request): View|Response
    {
        Gate::authorize('viewAny', Beneficiary::class);

        $search = $request->query('search', '');
        $search = is_string($search) ? trim($search) : '';
        $status = $request->query('status', '');
        $status = in_array($status, ['active', 'inactive'], true) ? $status : '';
        $tab = $request->query('tab') === 'caseloads' ? 'caseloads' : 'beneficiaries';
        $user = $request->user();
        $canManageCaseloads = Gate::allows('assignCaseworker', Beneficiary::class);

        $registryCaseworkers = User::query()->where('role', 'caseworker')
            ->when(! $canManageCaseloads, fn ($query) => $query->whereKey($user->id))
            ->select(['id', 'name', 'email', 'role', 'email_verified_at', 'approval_status'])
            ->withCount([
                'assignedBeneficiaries' => fn ($beneficiaries) => $beneficiaries->visibleTo($user),
            ])
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $caseworkerFilter = $canManageCaseloads ? $request->query('caseworker', '') : '';
        $caseworkerFilter = is_string($caseworkerFilter) ? $caseworkerFilter : '';
        $selectedCaseworker = $registryCaseworkers->first(fn ($account) => (string) $account->id === $caseworkerFilter);
        if ($caseworkerFilter !== 'unassigned' && ! $selectedCaseworker) {
            $caseworkerFilter = '';
        }
        $caseloadName = $caseworkerFilter === 'unassigned' ? 'Unassigned' : $selectedCaseworker?->name;
        $gridView = $request->query('view') === 'grid' ? 'grid' : '';
        $registryFilters = array_filter(['view' => $gridView, 'search' => $search, 'status' => $status, 'caseworker' => $caseworkerFilter],
            fn ($value) => $value !== '');
        $intakeRound = $user->isProjectDirector() ? $request->query('intake_round') : null;
        if (is_string($intakeRound) && ctype_digit($intakeRound)) {
            $registryFilters['intake_round'] = $intakeRound;
        }

        $beneficiaries = null;
        $unassignedCount = $canManageCaseloads
            ? Beneficiary::query()->visibleTo($user)->whereNull('caseworker_id')->count() : 0;
        if ($tab === 'beneficiaries') {
            $beneficiaries = Beneficiary::query()
                ->visibleTo($user)
                ->with('caseworker:id,name,email')
                ->when(isset($registryFilters['intake_round']), fn ($query) => $query->whereIn('beneficiaries.id',
                    BeneficiaryApplication::query()->where('ppi_intake_round_id', $intakeRound)->whereNotNull('beneficiary_id')->select('beneficiary_id')))
                ->when($status !== '', fn ($query) => $query->where('status', $status))
                ->when($caseworkerFilter === 'unassigned', fn ($query) => $query->whereNull('caseworker_id'))
                ->when($selectedCaseworker !== null, fn ($query) => $query->where('caseworker_id', $selectedCaseworker->id))
                ->matchingRegistrySearch($search)
                ->alphabetical()
                ->paginate(Beneficiary::REGISTRY_PAGE_SIZE)
                ->appends($registryFilters);
        }

        $caseworkers = Gate::allows('assignCaseworker', Beneficiary::class)
            ? $registryCaseworkers->filter(fn ($account) => $account->isEligibleCaseworker())->values()
            : collect();

        $view = view('beneficiaries.index', compact('beneficiaries', 'search', 'status', 'caseworkers',
            'registryCaseworkers', 'caseworkerFilter', 'caseloadName', 'registryFilters', 'tab', 'unassignedCount'));

        if ($request->header('X-Registry-Fragment') === 'results') {
            $fragments = $tab === 'caseloads' ? ['registry-caseload-results'] : ['registry-caseload', 'registry-results'];

            return response($view->fragments($fragments))->withHeaders([
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        return $view;
    }

    public function create(Request $request, ?BeneficiaryApplication $application = null): View|RedirectResponse|Response
    {
        if ($application === null && $request->user()?->isEligibleCaseworker()) {
            return redirect()->route('beneficiaries.index')
                ->with('error', 'Only Directors can add beneficiaries.');
        }

        Gate::authorize('create', Beneficiary::class);
        if ($application !== null) {
            Gate::authorize('viewAny', BeneficiaryApplication::class);
            abort_unless($application->status === 'approved' && $application->beneficiary_id === null, 409);
        }

        if ($request->has('caseworker_id')) {
            Gate::authorize('assignCaseworker', Beneficiary::class);
        }
        $caseworkers = Gate::allows('assignCaseworker', Beneficiary::class)
            ? User::eligibleCaseworkers()->orderBy('name')->orderBy('id')->get(['id', 'name', 'email'])
            : collect();
        $requestedCaseworkerId = $request->query('caseworker_id');
        $selectedCaseworkerId = (is_string($requestedCaseworkerId) || is_int($requestedCaseworkerId))
            ? $caseworkers->first(fn ($account) => (string) $account->id === (string) $requestedCaseworkerId)?->id
            : null;
        $preselectionUnavailable = $requestedCaseworkerId !== null && $requestedCaseworkerId !== '' && $selectedCaseworkerId === null;

        $formData = compact('caseworkers', 'selectedCaseworkerId', 'preselectionUnavailable', 'application');

        return $application === null
            ? view('beneficiaries.create', $formData)
            : response()->view('beneficiaries.create', $formData)->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, AccountNotificationService $notifications, BeneficiaryProfilePhoto $profilePhoto, ?BeneficiaryApplication $application = null): RedirectResponse
    {
        Gate::authorize('create', Beneficiary::class);
        if ($application !== null) {
            Gate::authorize('viewAny', BeneficiaryApplication::class);
            abort_unless($application->status === 'approved' && $application->beneficiary_id === null, 409);
        }

        if ($request->has('caseworker_id')) {
            Gate::authorize('assignCaseworker', Beneficiary::class);
        }
        $request->validate(['nfc_uid' => ['nullable', 'string', 'max:64']]);
        if ($request->filled('nfc_uid')) {
            $request->merge(['nfc_uid' => NfcCardUid::normalize($request->input('nfc_uid'))]);
        }

        $validated = $request->validate([
            'beneficiary_id' => [
                'required', 'string', 'max:50',
                'unique:beneficiaries,beneficiary_id',
            ],
            'full_name' => ['required', 'string', 'max:255'],
            'registered_at' => ['required', 'date'],
            'birthdate' => ['nullable', 'date', 'before_or_equal:today'],
            'address' => ['nullable', 'string', 'max:1000'],
            'guardian_name' => ['nullable', 'string', 'max:255'],
            'guardian_contact' => ['nullable', 'string', 'max:30'],
            'school' => ['nullable', 'string', 'max:255'],
            'grade_level' => ['nullable', 'string', 'max:50'],
            'sex' => ['nullable', 'in:female,male'],
            'photo' => [
                'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240',
            ],
            'nfc_uid' => NfcCardUid::rules(required: false),
            'caseworker_id' => ['bail', 'nullable', 'integer', 'min:1', function ($attribute, $value, $fail) {
                if (! User::eligibleCaseworkers()->whereKey($value)->exists()) {
                    $fail(self::CASEWORKER_ERROR);
                }
            }],
        ], NfcCardUid::messages());

        $nfcUid = $validated['nfc_uid'] ?? null;
        $caseworkerId = $validated['caseworker_id'] ?? null;
        unset($validated['photo'], $validated['nfc_uid'], $validated['caseworker_id']);

        // Registration is for beneficiaries already approved by RLCP.
        $validated['status'] = 'active';
        $photo = $request->file('photo');

        $operationId = (string) Str::uuid();
        try {
            $beneficiary = DB::transaction(function () use ($validated, $nfcUid, $caseworkerId, $notifications, $operationId, $application, $request, $photo, $profilePhoto): Beneficiary {
                $enrollment = null;
                if ($application !== null) {
                    $enrollment = BeneficiaryApplication::query()->lockForUpdate()->findOrFail($application->id);
                    Gate::forUser(User::query()->lockForUpdate()->findOrFail($request->user()->id))->authorize('viewAny', BeneficiaryApplication::class);
                    abort_unless($enrollment->status === 'approved' && $enrollment->beneficiary_id === null, 409);
                    $ppi = $enrollment->ppiApplication()->lockForUpdate()->first();
                    abort_if($ppi !== null && ! $ppi->guardianReadyForApproval(), 409, 'Guardian consent and verification are required before enrollment.');
                }
                $caseworker = null;
                if ($caseworkerId !== null) {
                    $caseworker = User::eligibleCaseworkers()->whereKey($caseworkerId)->lockForUpdate()->first();
                    if (! $caseworker) {
                        throw ValidationException::withMessages(['caseworker_id' => self::CASEWORKER_ERROR]);
                    }
                }
                if ($nfcUid !== null) {
                    // Availability can change after scanning or initial form validation.
                    Validator::make(['nfc_uid' => $nfcUid], [
                        'nfc_uid' => NfcCardUid::rules(),
                    ], NfcCardUid::messages())->validate();
                }

                $record = new Beneficiary($validated);
                if ($caseworker !== null) {
                    Gate::authorize('assignCaseworker', $record);
                    $record->caseworker()->associate($caseworker);
                }
                $record->nfc_uid = $nfcUid;
                abort_unless($record->save(), 500, 'Unable to save the beneficiary.');
                if ($photo !== null) {
                    $profilePhoto->replace($record, $photo, []);
                }
                if ($caseworker !== null) {
                    $notifications->assignmentsChanged([$caseworker->id => ['added' => 1, 'removed' => 0]], $operationId);
                }
                if ($enrollment !== null) {
                    app(ApplicationEnrollment::class)->link($enrollment, $record, $request->user());
                }

                return $record;
            }, 3);
        } catch (\Throwable $exception) {
            if ($exception instanceof UniqueConstraintViolationException
                && (NfcCardUid::isConflict($exception)
                    || ($nfcUid !== null && Beneficiary::withTrashed()->where('nfc_uid', $nfcUid)->exists()))) {
                throw ValidationException::withMessages(['nfc_uid' => NfcCardUid::OWNERSHIP_ERROR]);
            }

            throw $exception;
        }

        return redirect()
            ->route('beneficiaries.show', $beneficiary)
            ->with('success', $application === null ? 'Beneficiary registered successfully.' : 'Beneficiary registered and application marked Enrolled.');
    }

    public function edit(Request $request, Beneficiary $beneficiary): View
    {
        Gate::authorize('update', $beneficiary);

        return view('beneficiaries.edit', ['beneficiary' => $beneficiary, 'registryReturn' => $this->registryReturn($request)]);
    }

    public function update(Request $request, Beneficiary $beneficiary, BeneficiaryProfilePhoto $profilePhoto): RedirectResponse
    {
        Gate::authorize('update', $beneficiary);

        $validated = $request->validate([
            'beneficiary_id' => [
                'required',
                'string',
                'max:50',
                Rule::unique('beneficiaries', 'beneficiary_id')
                    ->ignore($beneficiary),
            ],
            'full_name' => ['required', 'string', 'max:255'],
            'registered_at' => ['required', 'date'],
            'birthdate' => ['nullable', 'date', 'before_or_equal:today'],
            'address' => ['nullable', 'string', 'max:1000'],
            'guardian_name' => ['nullable', 'string', 'max:255'],
            'guardian_contact' => ['nullable', 'string', 'max:30'],
            'school' => ['nullable', 'string', 'max:255'],
            'grade_level' => ['nullable', 'string', 'max:50'],
            'sex' => ['nullable', 'in:female,male'],
            'photo' => [
                'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240',
            ],
        ]);

        unset($validated['photo']);

        if ($request->hasFile('photo')) {
            $profilePhoto->replace($beneficiary, $request->file('photo'), $validated);
        } else {
            $beneficiary->update($validated);
        }

        return redirect()
            ->route('beneficiaries.show', [$beneficiary, 'return' => $this->registryReturn($request)])
            ->with('success', 'Beneficiary updated successfully.');
    }

    public function updateIdentity(Request $request, Beneficiary $beneficiary): JsonResponse
    {
        Gate::authorize('updateAttendanceIdentity', $beneficiary);

        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'beneficiary_id' => ['required', 'string', 'max:50', Rule::unique('beneficiaries', 'beneficiary_id')->ignore($beneficiary)],
            'expected_name' => ['required', 'string', 'max:255'],
            'expected_reference' => ['required', 'string', 'max:50'],
        ]);

        try {
            return DB::transaction(function () use ($beneficiary, $data): JsonResponse {
                $current = Beneficiary::withTrashed()->lockForUpdate()->findOrFail($beneficiary->id);
                Gate::authorize('updateAttendanceIdentity', $current);
                abort_if($current->full_name !== $data['expected_name'] || $current->beneficiary_id !== $data['expected_reference'],
                    409, 'The beneficiary changed. Refresh the sheet and try again.');

                $current->update(['full_name' => $data['full_name'], 'beneficiary_id' => $data['beneficiary_id']]);

                return response()->json(['name' => $current->full_name, 'reference' => $current->beneficiary_id]);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['beneficiary_id' => 'This beneficiary ID is already in use.']);
        }
    }

    public function archived(Request $request): View
    {
        Gate::authorize('viewArchived', Beneficiary::class);

        $search = trim((string) $request->query('search', ''));

        $beneficiaries = Beneficiary::onlyTrashed()
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('beneficiary_id', 'like', "%{$search}%")
                        ->orWhere('full_name', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('deleted_at')
            ->paginate(10)
            ->withQueryString();

        return view('beneficiaries.archived', compact('beneficiaries', 'search'));
    }

    public function destroy(Request $request, Beneficiary $beneficiary): RedirectResponse
    {
        Gate::authorize('delete', $beneficiary);

        $beneficiary->delete();

        $return = $this->registryReturn($request);
        $response = redirect()->to($return ?? route('beneficiaries.archived'));
        if (Gate::allows('restore', $beneficiary)) {
            $response->with('archived_beneficiary_id', $beneficiary->id);
        }

        return $response
            ->with('success', 'Beneficiary moved to Trash. You can restore this record from there.');
    }

    public function restore(Request $request, string $beneficiary): RedirectResponse
    {
        Gate::authorize('viewArchived', Beneficiary::class);

        $record = Beneficiary::onlyTrashed()->findOrFail($beneficiary);
        Gate::authorize('restore', $record);
        $record->restore();

        return redirect()->to($this->registryReturn($request) ?? route('beneficiaries.show', $record))
            ->with('success', 'Beneficiary restored successfully.');
    }

    public function show(Request $request, Beneficiary $beneficiary): View|JsonResponse|Response
    {
        Gate::authorize('view', $beneficiary);

        if ($request->query('preview') === '1') {
            return response()->json([
                'name' => $beneficiary->full_name,
                'identifier' => $beneficiary->beneficiary_id,
                'status' => ucfirst($beneficiary->status),
                'registeredOn' => $beneficiary->registered_at?->format('M j, Y'),
                'caseworker' => $beneficiary->caseworker?->name,
            ])->header('Cache-Control', 'private, no-store');
        }

        $registryReturn = $this->registryReturn($request);
        $detailsTab = match ($request->query('tab')) {
            'attendance' => 'attendance',
            'assistance' => 'assistance',
            default => 'profile',
        };
        $attendances = ActivityAttendance::query()
            ->with('activity')
            ->where('beneficiary_id', $beneficiary->id)
            ->orderByDesc('checked_in_at')
            ->paginate(10)->appends(['tab' => 'attendance', 'return' => $registryReturn]);

        $assistanceTransactions = AssistanceTransaction::query()
            ->with('recorder')
            ->where('beneficiary_id', $beneficiary->id)
            ->orderByDesc('released_at')
            ->paginate(10, ['*'], 'assistance_page')->appends(['tab' => 'assistance', 'return' => $registryReturn]);

        $cardAttendanceActivities = $beneficiary->nfc_uid !== null
            && $request->session()->get('nfc_card_uid') === $beneficiary->nfc_uid
            ? ProgramActivity::query()->whereDate('activity_date', today())->whereNull('attendance_closed_at')
                ->where('attendance_check_in_paused', false)->orderBy('title')->limit(20)->get(['id', 'title', 'location'])
            : collect();

        $inDrawer = $request->query('drawer') === '1';
        $view = view('beneficiaries.show', compact(
            'beneficiary',
            'attendances',
            'cardAttendanceActivities',
            'assistanceTransactions',
            'registryReturn',
            'detailsTab',
            'inDrawer',
        ));

        return $inDrawer
            ? response($view->fragment('beneficiary-record'))->header('Cache-Control', 'private, no-store')
            : $view;
    }

    private function registryReturn(Request $request): ?string
    {
        $return = $request->query('return');
        if (! is_string($return) || strlen($return) > 1200 || preg_match('/[\x00-\x1f\x7f]/', $return)) {
            return null;
        }

        $path = explode('?', $return, 2)[0];
        $allowedPaths = [route('beneficiaries.index', absolute: false), route('my-caseload.index', absolute: false)];

        return in_array($path, $allowedPaths, true) ? $return : null;
    }
}
