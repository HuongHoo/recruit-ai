<?php

namespace App\Http\Controllers\Employer;

use App\Enums\ApplicationStatus;
use App\Enums\InterviewStatus;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Interview;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Recruitment progress per team member for a week or a month.
 */
class KpiController extends Controller
{
    /** Metric key => [label, dot colour]. */
    public const METRICS = [
        'jobs' => ['Tin đã đăng', 'bg-teal-500'],
        'applications' => ['Nhận hồ sơ', 'bg-slate-400'],
        'interviews' => ['Nhận phỏng vấn', 'bg-amber-400'],
        'passed' => ['Đã tuyển', 'bg-emerald-500'],
        'rejected' => ['Bị loại', 'bg-red-400'],
    ];

    public function __invoke(Request $request): View
    {
        $filters = $request->validate([
            'period' => ['nullable', Rule::in(['week', 'month'])],
            'week' => ['nullable', 'regex:/^\d{4}-W\d{2}$/'],
            'month' => ['nullable', 'date_format:Y-m'],
        ]);

        $period = $filters['period'] ?? 'week';
        if ($period === 'month') {
            $from = isset($filters['month']) ? Carbon::createFromFormat('Y-m', $filters['month'])->startOfMonth() : now()->startOfMonth();
            $to = $from->copy()->endOfMonth();
        } else {
            $from = isset($filters['week'])
                ? Carbon::now()->setISODate((int) substr($filters['week'], 0, 4), (int) substr($filters['week'], 6, 2))->startOfWeek()
                : now()->startOfWeek();
            $to = $from->copy()->endOfWeek();
        }

        // The team is currently the employer account itself; the table is built per member to allow more later.
        $members = collect([$request->user()]);

        $rows = $members->map(function (User $member) use ($period, $from, $to): array {
            $jobDates = $member->jobPosts()
                ->whereBetween('created_at', [$from, $to])
                ->get(['created_at'])
                ->pluck('created_at');

            $apps = Application::query()
                ->whereRelation('jobPost', 'user_id', $member->id)
                ->where(fn ($q) => $q->whereBetween('created_at', [$from, $to])->orWhereBetween('status_changed_at', [$from, $to]))
                ->get(['status', 'created_at', 'status_changed_at']);

            $interviewDates = Interview::query()
                ->ownedBy($member)
                ->where('status', '!=', InterviewStatus::Cancelled)
                ->whereBetween('scheduled_at', [$from, $to])
                ->get(['scheduled_at'])
                ->pluck('scheduled_at');

            return [
                'member' => $member,
                'totals' => $this->metricsFrom($from, $to, $jobDates, $apps, $interviewDates),
                'breakdown' => $this->buckets($period, $from, $to)->map(fn (array $bucket) => [
                    'label' => $bucket['label'],
                    'values' => $this->metricsFrom($bucket['from'], $bucket['to'], $jobDates, $apps, $interviewDates),
                ]),
            ];
        });

        $team = collect(array_keys(self::METRICS))->mapWithKeys(fn (string $key) => [$key => $rows->sum(fn ($row) => $row['totals'][$key])]);

        return view('employer.kpi.index', [
            'period' => $period,
            'from' => $from,
            'to' => $to,
            'rows' => $rows,
            'team' => $team,
            'metrics' => self::METRICS,
            'prev' => $this->periodQuery($period, $period === 'month' ? $from->copy()->subMonth() : $from->copy()->subWeek()),
            'next' => $this->periodQuery($period, $period === 'month' ? $from->copy()->addMonth() : $from->copy()->addWeek()),
            'isCurrent' => now()->between($from, $to),
        ]);
    }

    /**
     * @param  Collection<int, Carbon>  $jobDates
     * @param  Collection<int, Application>  $apps
     * @param  Collection<int, Carbon>  $interviewDates
     * @return array<string, int>
     */
    private function metricsFrom(Carbon $from, Carbon $to, Collection $jobDates, Collection $apps, Collection $interviewDates): array
    {
        $between = fn (?Carbon $dt): bool => $dt !== null && $dt->betweenIncluded($from, $to);

        return [
            'jobs' => $jobDates->filter($between)->count(),
            'applications' => $apps->filter(fn (Application $a): bool => $between($a->created_at))->count(),
            'interviews' => $interviewDates->filter($between)->count(),
            'passed' => $apps->filter(fn (Application $a): bool => $a->status === ApplicationStatus::Passed && $between($a->status_changed_at))->count(),
            'rejected' => $apps->filter(fn (Application $a): bool => $a->status === ApplicationStatus::Rejected && $between($a->status_changed_at))->count(),
        ];
    }

    /**
     * Days of the week, or weeks of the month, for the expandable breakdown.
     *
     * @return Collection<int, array{label: string, from: Carbon, to: Carbon}>
     */
    private function buckets(string $period, Carbon $from, Carbon $to)
    {
        $days = ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];
        $buckets = collect();

        for ($start = $from->copy(); $start->lte($to);) {
            $end = $period === 'week' ? $start->copy()->endOfDay() : $start->copy()->endOfWeek()->min($to);
            $buckets->push([
                'label' => $period === 'week'
                    ? $days[$start->dayOfWeekIso - 1].' '.$start->format('d/m')
                    : $start->format('d/m').' – '.$end->format('d/m'),
                'from' => $start->copy(),
                'to' => $end->copy(),
            ]);
            $start = $end->copy()->addSecond()->startOfDay();
        }

        return $buckets;
    }

    /**
     * @return array<string, string>
     */
    private function periodQuery(string $period, Carbon $date): array
    {
        return $period === 'month'
            ? ['period' => 'month', 'month' => $date->format('Y-m')]
            : ['period' => 'week', 'week' => $date->format('o-\WW')];
    }
}
