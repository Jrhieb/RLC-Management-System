<?php

namespace App\Http\Controllers;

use App\Models\Beneficiary;
use App\Models\BeneficiaryApplication;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Ang personal caseload ng caseworker — assigned beneficiaries lang.
 *
 * Para saan: sariling workspace, hindi org-wide view.
 */
class MyCaseloadController extends Controller
{
    public function folders(Request $request): Response
    {
        Gate::authorize('viewMyCaseload', Beneficiary::class);

        $worker = $request->user();
        $beneficiaryCount = $worker->assignedBeneficiaries()->visibleTo($worker)->count();
        $applicationCount = BeneficiaryApplication::query()->where('assigned_caseworker_id', $worker->id)->count();

        return response()->view('beneficiaries.my-caseload-folders', compact('beneficiaryCount', 'applicationCount'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request): View|Response
    {
        Gate::authorize('viewMyCaseload', Beneficiary::class);
        $search = $request->query('search', '');
        $search = is_string($search) ? trim($search) : '';
        $status = $request->query('status', '');
        $status = in_array($status, ['active', 'inactive'], true) ? $status : '';
        $gridView = $request->query('view') === 'grid' ? 'grid' : '';
        $registryFilters = array_filter(['view' => $gridView, 'search' => $search, 'status' => $status], fn ($value) => $value !== '');
        $fromRegistry = $request->query('from') === 'registry';
        if ($fromRegistry) {
            $registryFilters['from'] = 'registry';
        }

        // The owner always comes from authentication. Ignore caseworker, user,
        // caseworker_id, tab and archived parameters, including array values.
        $beneficiaries = $request->user()->assignedBeneficiaries()->with('caseworker:id,name,email')
            ->visibleTo($request->user())
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->matchingRegistrySearch($search)
            ->alphabetical()->paginate(Beneficiary::REGISTRY_PAGE_SIZE)->appends($registryFilters);

        $view = view('beneficiaries.index', [
            'isMyCaseload' => true, 'beneficiaries' => $beneficiaries, 'search' => $search, 'status' => $status,
            'registryFilters' => $registryFilters, 'caseworkerFilter' => '', 'caseloadName' => $request->user()->name,
            'caseloadBackUrl' => $fromRegistry ? route('beneficiaries.index', ['tab' => 'caseloads']) : route('my-caseload.folders'),
            'caseloadBackLabel' => $fromRegistry ? 'Back to Caseloads' : 'Back to My Caseload',
            'caseworkers' => collect(), 'registryCaseworkers' => collect(), 'tab' => 'beneficiaries', 'unassignedCount' => 0,
        ]);

        if ($request->header('X-Registry-Fragment') === 'results') {
            return response($view->fragments(['registry-caseload', 'registry-results']))->withHeaders([
                'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        return $view;
    }
}
