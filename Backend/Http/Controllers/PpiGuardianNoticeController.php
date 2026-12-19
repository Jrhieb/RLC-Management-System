<?php

namespace App\Http\Controllers;

use App\Models\PpiGuardianNotice;
use App\Models\PpiHouseholdApplication;
use App\Services\PpiGuardianResultDelivery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Ang guardian notice actions — send at track ng delivery.
 *
 * Para saan: staff follow-up sa PPI result communication.
 */
class PpiGuardianNoticeController extends Controller
{
    public function __invoke(Request $request, PpiHouseholdApplication $application, PpiGuardianNotice $notice): RedirectResponse
    {
        DB::transaction(function () use ($request, $application, $notice): void {
            $case = $application->beneficiaryApplication()->lockForUpdate()->first();
            if ($case) {
                Gate::authorize('view', $case);
            } else {
                Gate::authorize('view', $application);
            }
            $event = $application->guardianNotices()->whereKey($notice->id)->lockForUpdate()->firstOrFail();
            if ($event->status === 'call_needed') {
                $event->update(['status' => 'completed', 'completed_by' => $request->user()->id]);

                return;
            }
            abort_unless($event->status === 'failed', 409);
            $event->update(['status' => 'pending']);
            app(PpiGuardianResultDelivery::class)->enqueue($event->id);
        });

        return back()->with('status', 'Guardian communication updated.');
    }
}
