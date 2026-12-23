<?php

namespace App\Services;

use App\Enums\PpiApplicationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ApplicationWorkspace
{
    public const STAGES = [
        'Screening & shortlist',
        'Assignment & assessment',
        'Director review',
        'Orientation & enrollment',
        'Completed',
    ];

    public const STATUSES = [
        'submitted', 'pending_review', 'under_review', 'for_assessment', 'needs_information',
        'assessment_complete', 'for_decision', 'waitlisted', 'approved', 'declined',
        'did_not_pass_screening', 'closed', 'orientation', 'enrolled', 'withdrawn',
    ];

    public static function label(string $status): string
    {
        return PpiApplicationStatus::tryFrom($status)?->label() ?? Str::headline($status);
    }

    /** @return array{filters: array<string, mixed>, statusCounts: array<string, int>, roundOptions: Collection} */
    public function prepare(Request $request, Builder $query, bool $ppi = false): array
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'in:'.implode(',', self::STATUSES)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
            'barangay' => ['nullable', 'string', 'max:255'],
            'score' => ['nullable', 'in:at-most-28,over-28,unavailable'],
            'stage' => ['nullable', 'in:0,1,2,3,4'],
            'round' => ['nullable', 'integer', 'min:1'],
        ]);

        $table = $query->getModel()->getTable();
        $roundColumn = $ppi
            ? '(select ppi_intake_round_id from beneficiary_applications where beneficiary_applications.id = ppi_household_applications.beneficiary_application_id)'
            : $table.'.ppi_intake_round_id';
        $statusColumn = $ppi
            ? 'coalesce((select status from beneficiary_applications where beneficiary_applications.id = ppi_household_applications.beneficiary_application_id), ppi_household_applications.status)'
            : $table.'.status';
        $screening = $ppi
            ? "$roundColumn is null"
            : "($statusColumn = 'pending_review' or ($roundColumn is null and exists (select 1 from ppi_household_applications where beneficiary_application_id = $table.id and deleted_at is null)))";
        $stage = "case
            when $statusColumn in ('enrolled', 'closed', 'declined', 'did_not_pass_screening', 'withdrawn') then 4
            when $statusColumn in ('orientation', 'approved', 'waitlisted') then 3
            when $statusColumn = 'for_decision' then 2
            when $screening then 0
            else 1 end";

        $roundOptions = DB::table('ppi_intake_rounds')
            ->when(! $request->user()->isProjectDirector(), fn ($rounds) => $rounds->whereIn('id',
                DB::table('beneficiary_applications')->where('assigned_caseworker_id', $request->user()->id)
                    ->whereNotNull('ppi_intake_round_id')->select('ppi_intake_round_id')))
            ->orderByDesc('id')->pluck('name', 'id');
        if (isset($filters['stage'])) {
            $query->whereRaw("($stage) = ?", [(int) $filters['stage']]);
        }
        if (isset($filters['round'])) {
            $query->whereRaw("$roundColumn = ?", [(int) $filters['round']]);
        }
        $query->when($filters['q'] ?? null, function (Builder $records, string $term) use ($ppi, $table): void {
            $pattern = '%'.trim($term).'%';
            $records->where(function (Builder $matches) use ($pattern, $ppi, $table): void {
                $matches->whereLike($table.'.reference', $pattern)
                    ->orWhereLike($table.'.guardian_name', $pattern);
                if ($ppi) {
                    $matches->orWhereLike($table.'.legacy_reference', $pattern)->orWhereLike($table.'.child_first_name', $pattern)
                        ->orWhereLike($table.'.child_last_name', $pattern)
                        ->orWhereLike(DB::raw("concat({$table}.child_first_name, ' ', {$table}.child_last_name)"), $pattern);
                } else {
                    $matches->orWhereHas('ppiApplication', fn (Builder $household) => $household
                        ->whereLike('reference', $pattern)->orWhereLike('legacy_reference', $pattern)->orWhereLike('child_first_name', $pattern)
                        ->orWhereLike('child_last_name', $pattern));
                }
            });
        });
        $query->when($filters['barangay'] ?? null, fn (Builder $records, string $barangay) => $records->whereLike($table.'.barangay', trim($barangay)));
        $date = $ppi ? $table.'.submitted_at' : DB::raw(
            'coalesce((select submitted_at from ppi_household_applications where beneficiary_application_id = beneficiary_applications.id and deleted_at is null limit 1), beneficiary_applications.created_at)'
        );
        $query->when($filters['from'] ?? null, fn (Builder $records, string $from) => $records
            ->where($date, '>=', CarbonImmutable::parse($from, 'Asia/Manila')->startOfDay()->utc()));
        $query->when($filters['to'] ?? null, fn (Builder $records, string $to) => $records
            ->where($date, '<', CarbonImmutable::parse($to, 'Asia/Manila')->addDay()->startOfDay()->utc()));

        if ($status = $filters['status'] ?? null) {
            if ($ppi) {
                $query->where(fn (Builder $records) => $records
                    ->whereHas('beneficiaryApplication', fn (Builder $cases) => $cases->where('status', $status))
                    ->orWhere(fn (Builder $unlinked) => $unlinked->whereDoesntHave('beneficiaryApplication')->where($table.'.status', $status)));
            } else {
                $query->where($table.'.status', $status);
            }
        }
        if ($score = $filters['score'] ?? null) {
            $byScore = fn (Builder $records) => match ($score) {
                'at-most-28' => $records->where('ppi_score', '<=', config('ppi.passing_score')),
                'over-28' => $records->where('ppi_score', '>', config('ppi.passing_score')),
                'unavailable' => $records->whereNull('ppi_score'),
            };
            if ($ppi) {
                $byScore($query);
            } elseif ($score === 'unavailable') {
                $query->whereDoesntHave('ppiApplication', fn (Builder $records) => $records->whereNotNull('ppi_score'));
            } else {
                $query->whereHas('ppiApplication', $byScore);
            }
        }

        $columns = [$table.'.status'];
        if ($ppi) {
            $columns[] = $table.'.beneficiary_application_id';
        }
        $summary = DB::query()->fromSub($query->clone()->reorder()->select($columns)->toBase(), 'workspace_records');
        $statusExpression = 'workspace_records.status';
        if ($ppi) {
            $summary->leftJoin('beneficiary_applications as case_status', 'case_status.id', '=', 'workspace_records.beneficiary_application_id');
            $statusExpression = "coalesce(case_status.status, {$statusExpression})";
        }
        $statusCounts = $summary->selectRaw("{$statusExpression} as workspace_status, count(*) as total")
            ->groupByRaw($statusExpression)->pluck('total', 'workspace_status')
            ->map(fn ($count): int => (int) $count)->sortKeys()->all();

        if ($query->getQuery()->columns === null) {
            $query->select($table.'.*');
        }
        $query->selectRaw("$stage as workspace_stage");
        if (! $request->filled('queue') || $request->query('queue') === 'all') {
            $query->orderBy('workspace_stage');
        }

        return compact('filters', 'statusCounts', 'roundOptions');
    }
}
