<?php

namespace App\Http\Controllers;

use App\Models\AssistanceTransaction;
use App\Models\Beneficiary;
use App\Models\User;
use App\Services\AssistanceRelease;
use App\Services\MonthlyReportLayout;
use App\Support\NfcCardUid;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ang assistance workspace — record at list ng released help.
 *
 * Para saan: isang submission token per release, para hindi ma-double ang record.
 */
class AssistanceTransactionController extends Controller
{
    public function create(Beneficiary $beneficiary): View
    {
        Gate::authorize('update', $beneficiary);

        abort_unless(
            $beneficiary->status === 'active',
            403,
            'Assistance releases can only be recorded for active beneficiaries.'
        );

        return view('assistance.create', compact('beneficiary'));
    }

    public function store(Request $request, Beneficiary $beneficiary): RedirectResponse
    {
        Gate::authorize('update', $beneficiary);

        abort_unless(
            $beneficiary->status === 'active',
            403,
            'Assistance releases can only be recorded for active beneficiaries.'
        );

        $validated = $request->validate([
            'submission_token' => ['required', 'uuid'],
            'category' => [
                'required',
                Rule::in(array_keys(AssistanceRelease::categories())),
            ],
            'item_name' => ['required', 'string', 'max:255'],
            'quantity' => ['required', 'numeric', 'integer', 'min:1', 'max:100000'],
            'released_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        // rlc-assistance-idempotency
        $releasedAt = Carbon::createFromFormat(
            '!Y-m-d\TH:i',
            $validated['released_at'],
            'Asia/Manila'
        )->utc();

        $data = [
            'category' => $validated['category'],
            'item_name' => $validated['item_name'],
            'quantity' => (int) $validated['quantity'],
            'released_at' => $releasedAt,
            'notes' => $validated['notes'] ?? null,
            'recorded_by' => $request->user()->id,
        ];

        $token = ['submission_token' => strtolower($validated['submission_token'])];
        $transaction = AssistanceTransaction::query()->where($token)->first();

        if (! $transaction) {
            try {
                $transaction = AssistanceRelease::record($beneficiary, $token + $data + ['source' => 'manual']);
            } catch (UniqueConstraintViolationException $exception) {
                // Only a submission-token conflict can be a replay.
                if ($exception->columns !== ['submission_token']
                    && $exception->index !== 'assistance_transactions_submission_token_unique') {
                    throw $exception;
                }
                $transaction = AssistanceTransaction::query()->where($token)->first() ?? throw $exception;
            }

            if (! $transaction->wasRecentlyCreated && $transaction->submission_token !== $token['submission_token']) {
                throw ValidationException::withMessages([
                    'category' => AssistanceRelease::categories()[$data['category']].' was already recorded for this beneficiary on that date.',
                ]);
            }
        }

        abort_unless($transaction->exists, 500, 'Assistance release could not be saved. Please try again.');

        if (! $transaction->wasRecentlyCreated) {
            foreach (['beneficiary_id' => $beneficiary->id] + $data as $field => $value) {
                $matches = $field === 'released_at'
                    ? $transaction->released_at->equalTo($releasedAt)
                    : (string) $transaction->getAttribute($field) === (string) $value;

                if (! $matches) {
                    throw ValidationException::withMessages([
                        'submission_token' => 'This form was already used for a different release. Reload the profile and open a new form.',
                    ]);
                }
            }
        }

        return redirect()
            ->route('beneficiaries.show', $beneficiary)
            ->with('success', $transaction->wasRecentlyCreated
                ? 'Assistance release recorded successfully.'
                : 'This release was already saved. No duplicate record was created.');
    }

    /** The monthly Assistance sheet, as a page or as its data. */
    public function index(Request $request): View|JsonResponse
    {
        Gate::authorize('viewAny', Beneficiary::class);

        if (! $request->expectsJson()) {
            return view('activities.wla', ['assistanceSheet' => true]);
        }

        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? null;

        return response()->json([
            'rows' => $this->sheet($request->user(), $this->month($month)),
            'caseworkers' => $request->user()->isProjectDirector()
                ? User::query()->where('role', 'caseworker')->orderBy('name')->get(['id', 'name']) : [],
        ])->header('Cache-Control', 'private, no-store');
    }

    /** Records today's release from a card tap, or by hand when the card is missing. */
    public function release(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Beneficiary::class);
        $validated = $request->validate([
            'category' => ['required', Rule::in(array_keys(AssistanceRelease::categories()))],
            'item_name' => ['nullable', 'required_if:category,other', 'string', 'max:255'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'nfc_uid' => ['nullable', 'string', 'max:64'],
            'beneficiary_id' => ['required_without:nfc_uid', 'nullable', 'integer'],
        ], [
            'category.required' => 'Choose the type of assistance first.',
            'item_name.required_if' => 'Describe the assistance for Other particulars.',
        ]);

        $query = Beneficiary::withTrashed()->visibleTo($request->user());
        $tapped = filled($validated['nfc_uid'] ?? null);
        if ($tapped) {
            $uid = validator(['nfc_uid' => NfcCardUid::normalize($validated['nfc_uid'])], [
                'nfc_uid' => NfcCardUid::formatRules(),
            ], NfcCardUid::messages())->validate()['nfc_uid'];
            $beneficiary = $query->where('nfc_uid', $uid)->first();
            if (! $beneficiary) {
                throw ValidationException::withMessages(['nfc_uid' => 'No beneficiary is linked to this card.']);
            }
            if (isset($validated['beneficiary_id']) && $beneficiary->id !== (int) $validated['beneficiary_id']) {
                throw ValidationException::withMessages(['nfc_uid' => 'This card belongs to another beneficiary. Nothing was recorded.']);
            }
        } else {
            $beneficiary = $query->findOrFail((int) $validated['beneficiary_id']);
        }

        if ($beneficiary->trashed() || $beneficiary->status !== 'active') {
            throw ValidationException::withMessages(['beneficiary_id' => 'Assistance releases can only be recorded for active beneficiaries.']);
        }
        Gate::authorize('update', $beneficiary);

        $transaction = AssistanceRelease::record($beneficiary, [
            'category' => $validated['category'],
            'item_name' => $validated['item_name'] ?? AssistanceRelease::categories()[$validated['category']],
            'quantity' => (int) $validated['quantity'],
            'released_at' => now('UTC'),
            'source' => $tapped ? 'nfc' : 'manual',
            'recorded_by' => $request->user()->id,
        ]);

        return response()->json([
            'result' => $transaction->wasRecentlyCreated ? 'created' : 'duplicate',
            'beneficiary' => [
                'id' => $beneficiary->id,
                'name' => $beneficiary->full_name,
                'reference' => $beneficiary->beneficiary_id,
                'photo' => $beneficiary->photo_path ? route('beneficiaries.photo', $beneficiary) : null,
            ],
        ], $transaction->wasRecentlyCreated ? 201 : 200);
    }

    public function history(Request $request, string $beneficiaryId): JsonResponse
    {
        $beneficiary = Beneficiary::withTrashed()->visibleTo($request->user())->findOrFail((int) $beneficiaryId);
        $labels = AssistanceRelease::categories();

        return response()->json(AssistanceTransaction::query()->where('beneficiary_id', $beneficiary->id)->with('recorder:id,name')
            ->latest('released_at')->latest('id')->limit(50)->get()
            ->map(fn (AssistanceTransaction $release) => [
                'id' => $release->id,
                'category' => $labels[$release->category] ?? $release->category,
                'item' => $release->item_name,
                'quantity' => $release->quantity,
                'released' => $release->released_at->toIso8601String(),
                'source' => $release->source,
                'recorder' => $release->recorder?->name,
            ]))->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request): Response
    {
        Gate::authorize('viewAny', Beneficiary::class);
        $filters = $request->validate(MonthlyReportLayout::rules());
        $user = $request->user();
        abort_if(isset($filters['caseworker']) && ! $user->isProjectDirector() && (int) $filters['caseworker'] !== $user->id, 403);

        $month = $this->month($filters['month']);
        $caseworker = isset($filters['caseworker']) ? (int) $filters['caseworker'] : null;
        $filename = 'assistance-'.$month->format('Y-m');
        if ($filters['format'] === 'csv') {
            return $this->csv($user, $month, $caseworker, $filename.'.csv', (bool) ($filters['csv_headers'] ?? true));
        }

        $rows = $this->sheet($user, $month, $caseworker);
        $categories = AssistanceRelease::categories();

        return MonthlyReportLayout::respond('assistance.monthly-report', MonthlyReportLayout::data($rows, $filters) + [
            'month' => $month,
            'categories' => $categories,
            'totals' => array_map(fn (string $key) => array_sum(array_column(array_column($rows, 'counts'), $key)), array_combine(array_keys($categories), array_keys($categories))),
            'caseworkerName' => $caseworker ? User::query()->whereKey($caseworker)->value('name') : ($user->isProjectDirector() ? 'All caseworkers' : $user->name),
            'print' => $filters['format'] === 'print',
            'preview' => $filters['format'] === 'preview',
        ], count($rows), $filename.'.pdf');
    }

    private function month(?string $month): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m', $month ?? now('Asia/Manila')->format('Y-m'), 'Asia/Manila');
    }

    /**
     * Releases in a Manila calendar month that this account may see.
     *
     * @return Builder<AssistanceTransaction>
     */
    private function releases(User $user, CarbonImmutable $month): Builder
    {
        return AssistanceTransaction::query()->visibleTo($user)
            ->where('released_at', '>=', $month->utc())->where('released_at', '<', $month->addMonth()->utc());
    }

    /** @return list<array<string, mixed>> */
    private function sheet(User $user, CarbonImmutable $month, ?int $caseworker = null): array
    {
        $counts = $this->releases($user, $month)->toBase()
            ->groupBy('beneficiary_id', 'category')->selectRaw('beneficiary_id, category, count(*) as total')
            ->get()->groupBy('beneficiary_id');
        $none = array_fill_keys(array_keys(AssistanceRelease::categories()), 0);
        $people = Beneficiary::withTrashed()->visibleTo($user)
            ->when($caseworker, fn ($query) => $query->where('caseworker_id', $caseworker))
            ->where(fn ($query) => $query
                ->whereIn('id', $this->releases($user, $month)->select('beneficiary_id'))
                ->orWhere(fn ($registered) => $registered->whereNull('deleted_at')
                    ->where('registered_at', '<', $month->addMonth()->toDateString())))
            ->orderByRaw("CASE WHEN sex = 'female' THEN 0 WHEN sex = 'male' THEN 1 ELSE 2 END")
            ->orderBy('full_name')->orderBy('id')
            ->get(['id', 'full_name', 'beneficiary_id', 'status', 'deleted_at', 'caseworker_id']);

        return array_values($people->values()->map(function (Beneficiary $person, int $index) use ($counts, $none): array {
            $released = array_replace($none, collect($counts->get($person->id, []))
                ->mapWithKeys(fn ($row) => [$row->category => (int) $row->total])->all());

            return [
                'id' => $person->id,
                'number' => $index + 1,
                'name' => $person->full_name,
                'reference' => $person->beneficiary_id,
                'caseworkerId' => $person->caseworker_id,
                'canRelease' => ! $person->trashed() && $person->status === 'active',
                'counts' => $released,
                'total' => array_sum($released),
            ];
        })->all());
    }

    private function csv(User $user, CarbonImmutable $month, ?int $caseworker, string $filename, bool $headers): StreamedResponse
    {
        $query = $this->releases($user, $month)->with(['beneficiary', 'recorder:id,name'])
            ->when($caseworker, fn ($releases) => $releases->whereHas('beneficiary', fn ($people) => $people->where('caseworker_id', $caseworker)))
            ->orderBy('released_at')->orderBy('id');

        return response()->streamDownload(function () use ($query, $headers): void {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            $safe = static fn (?string $value): string => preg_match('/^(?:\s*[=+\-@]|[\x09\x0D\x0A])/u', (string) $value) ? "'".$value : (string) $value;
            $labels = AssistanceRelease::categories();
            if ($headers) {
                fputcsv($output, ['Released (PHT)', 'Beneficiary ID', 'Beneficiary Name', 'Assistance', 'Item', 'Quantity', 'Recorded With', 'Recorded By'], ',', '"', '');
            }
            foreach ($query->lazy(500) as $release) {
                fputcsv($output, [
                    $release->released_at->timezone('Asia/Manila')->format('Y-m-d H:i'),
                    $safe($release->beneficiary?->beneficiary_id),
                    $safe($release->beneficiary?->full_name),
                    $labels[$release->category] ?? $safe($release->category),
                    $safe($release->item_name),
                    $release->quantity,
                    match ($release->source) {
                        'nfc' => 'NFC', 'manual' => 'Manual', default => ''
                    },
                    $safe($release->recorder?->name),
                ], ',', '"', '');
            }
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
