<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\DailyReport;
use App\Models\Expense;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Project;
use App\Models\ReportSnapshot;
use App\Models\Task;
use App\Models\Team;
use App\Models\TimeEntry;
use App\Models\User;
use App\Exports\ArrayExport;
use App\Services\ReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reportService) {}

    public function index()
    {
        $stats = [
            'total_hours'    => round(TimeEntry::whereNotNull('stopped_at')
                ->whereMonth('started_at', now()->month)->sum('duration_seconds') / 3600, 1),
            'tasks_completed'=> \App\Models\Task::where('status', 'done')
                ->whereMonth('updated_at', now()->month)->count(),
            'active_projects'=> Project::where('status', 'active')->count(),
            'team_members'   => User::where('is_active', true)->count(),
        ];

        $snapshots = ReportSnapshot::where('user_id', auth()->id())
            ->latest()->limit(10)->get();

        return Inertia::render('Reports/Index', [
            'stats'     => $stats,
            'snapshots' => $snapshots->map(fn ($s) => [
                'id'         => $s->id,
                'name'       => $s->name ?? 'Report',
                'created_at' => $s->created_at->diffForHumans(),
            ]),
        ]);
    }

    public function timeReport(Request $request)
    {
        $from = Carbon::parse($request->input('from', now()->startOfMonth()->format('Y-m-d')));
        $to   = Carbon::parse($request->input('to',   now()->format('Y-m-d')));

        $query = TimeEntry::with(['user', 'task', 'project'])
            ->whereNotNull('stopped_at')
            ->whereBetween('started_at', [$from->startOfDay(), $to->copy()->endOfDay()]);

        if ($request->filled('project_id')) $query->where('project_id', $request->project_id);
        if ($request->filled('user_id'))    $query->where('user_id',    $request->user_id);

        if ($request->filled('export')) {
            $entries = $query->with(['user', 'task', 'project'])->orderByDesc('started_at')->get();
            $rows = [
                ['Time Report — ' . $from->format('M j, Y') . ' to ' . $to->format('M j, Y')],
                ['Generated: ' . now()->format('M j, Y H:i')],
                [],
                ['Total Hours', 'Billable Hours', 'Entries'],
                [
                    round($entries->sum('duration_seconds') / 3600, 1) . 'h',
                    round($entries->where('is_billable', true)->sum('duration_seconds') / 3600, 1) . 'h',
                    $entries->count(),
                ],
                [],
                ['Date', 'Employee', 'Project', 'Task', 'Duration', 'Billable'],
            ];
            foreach ($entries as $e) {
                $rows[] = [
                    $e->started_at->format('Y-m-d'),
                    $e->user?->name ?? '—',
                    $e->project?->name ?? '—',
                    $e->task?->title ?? 'Manual entry',
                    $e->duration_formatted ?? '',
                    $e->is_billable ? 'Yes' : 'No',
                ];
            }
            $filename = 'time-report-' . $from->format('Y-m-d') . '-to-' . $to->format('Y-m-d') . '.xlsx';
            return Excel::download(new ArrayExport($rows, [1], 7), $filename);
        }

        $totalSecs   = (clone $query)->sum('duration_seconds');
        $totalHours  = round($totalSecs / 3600, 1);
        $days        = max(1, $from->diffInDays($to) + 1);

        $summary = [
            'total_hours'       => $totalHours,
            'billable_hours'    => round((clone $query)->where('is_billable', true)->sum('duration_seconds') / 3600, 1),
            'non_billable_hours'=> round((clone $query)->where('is_billable', false)->sum('duration_seconds') / 3600, 1),
            'entry_count'       => (clone $query)->count(),
            'avg_per_day'       => round($totalHours / $days, 1),
            'active_members'    => (clone $query)->distinct('user_id')->count('user_id'),
        ];

        $entries = $query->orderByDesc('started_at')->paginate(25);

        $byProject = TimeEntry::query()
            ->join('projects', 'time_entries.project_id', '=', 'projects.id')
            ->selectRaw('projects.id, projects.name as project_name, projects.color, sum(duration_seconds)/3600 as hours')
            ->whereNotNull('stopped_at')
            ->whereBetween('started_at', [$from->startOfDay(), $to->copy()->endOfDay()])
            ->when($request->filled('project_id'), fn($q) => $q->where('time_entries.project_id', $request->project_id))
            ->when($request->filled('user_id'), fn($q) => $q->where('time_entries.user_id', $request->user_id))
            ->groupBy('projects.id', 'projects.name', 'projects.color')
            ->orderByDesc('hours')
            ->get();

        $byUser = TimeEntry::query()
            ->join('users', 'time_entries.user_id', '=', 'users.id')
            ->selectRaw('users.id, users.name as user_name, users.avatar as avatar, sum(duration_seconds)/3600 as hours, count(*) as entry_count')
            ->whereNotNull('stopped_at')
            ->whereBetween('started_at', [$from->startOfDay(), $to->copy()->endOfDay()])
            ->when($request->filled('project_id'), fn($q) => $q->where('time_entries.project_id', $request->project_id))
            ->when($request->filled('user_id'), fn($q) => $q->where('time_entries.user_id', $request->user_id))
            ->groupBy('users.id', 'users.name', 'users.avatar')
            ->orderByDesc('hours')
            ->get();

        $byDay = TimeEntry::query()
            ->selectRaw('DATE(started_at) as day, sum(duration_seconds)/3600 as hours')
            ->whereNotNull('stopped_at')
            ->whereBetween('started_at', [$from->startOfDay(), $to->copy()->endOfDay()])
            ->when($request->filled('project_id'), fn($q) => $q->where('project_id', $request->project_id))
            ->when($request->filled('user_id'), fn($q) => $q->where('user_id', $request->user_id))
            ->groupBy('day')
            ->orderBy('day')
            ->pluck('hours', 'day');

        $projects = Project::orderBy('name')->get();
        $users    = User::where('is_active', true)->orderBy('name')->get();

        return Inertia::render('Reports/TimeReport', [
            'from'     => $from->format('Y-m-d'),
            'to'       => $to->format('Y-m-d'),
            'summary'  => $summary,
            'by_project' => $byProject->map(fn ($r) => [
                'name'  => $r->project_name,
                'color' => $r->color ?? '#6366f1',
                'hours' => round($r->hours, 1),
                'pct'   => $summary['total_hours'] > 0 ? round($r->hours / $summary['total_hours'] * 100) : 0,
            ])->values(),
            'by_user' => $byUser->map(fn ($r) => [
                'name'        => $r->user_name,
                'avatar_url'  => $r->avatar ? asset('storage/' . $r->avatar) : '',
                'hours'       => round($r->hours, 1),
                'entry_count' => $r->entry_count,
                'pct'         => $summary['total_hours'] > 0 ? round($r->hours / $summary['total_hours'] * 100) : 0,
                'progress_url'=> route('reports.employee-progress', $r->id),
            ])->values(),
            'hours_by_day' => $byDay->map(fn ($h) => round($h, 2)),
            'entries'  => $entries->through(fn ($e) => [
                'id'          => $e->id,
                'date'        => $e->started_at->format('M j'),
                'full_date'   => $e->started_at->format('Y-m-d'),
                'started_at'  => $e->started_at->format('H:i'),
                'stopped_at'  => $e->stopped_at?->format('H:i') ?? '—',
                'user_name'   => $e->user?->name ?? '—',
                'user_avatar' => $e->user?->avatar_url ?? '',
                'project'     => $e->project?->name ?? '—',
                'project_color'=> $e->project?->color ?? '#6366f1',
                'task'        => $e->task?->title ?? 'Manual entry',
                'duration'    => $e->duration_formatted ?? '',
                'is_billable' => $e->is_billable,
            ]),
            'projects' => $projects->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])->values(),
            'users'    => $users->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values(),
            'filters'  => $request->only('from', 'to', 'project_id', 'user_id'),
            'export_url' => route('reports.time'),
        ]);
    }

    public function projectReport(Request $request)
    {
        $query = Project::withCount('tasks');

        if ($request->filled('status'))  $query->where('status',  $request->status);
        if ($request->filled('team_id')) $query->where('team_id', $request->team_id);

        $projects = $query->orderBy('name')->paginate(20);
        $teams    = Team::orderBy('name')->get();

        $statusClasses = [
            'planning'  => 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400',
            'active'    => 'bg-emerald-100 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-400',
            'on_hold'   => 'bg-amber-100 dark:bg-amber-900/30 text-amber-700 dark:text-amber-400',
            'completed' => 'bg-violet-100 dark:bg-violet-900/30 text-violet-700 dark:text-violet-400',
            'archived'  => 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-500',
        ];

        return Inertia::render('Reports/ProjectReport', [
            'projects' => $projects->through(fn ($p) => [
                'id'          => $p->id,
                'name'        => $p->name,
                'color'       => $p->color ?? '#6366f1',
                'initial'     => strtoupper(substr($p->name, 0, 1)),
                'status'      => $p->status,
                'status_label'=> ucfirst(str_replace('_', ' ', $p->status)),
                'status_class'=> $statusClasses[$p->status] ?? $statusClasses['planning'],
                'team'        => $p->team?->name ?? 'No team',
                'progress'    => $p->progress_percentage ?? 0,
                'tasks_count' => $p->tasks_count,
                'hours_logged'=> 0,
                'due_date'    => $p->due_date?->format('M j, Y'),
                'show_url'      => route('projects.show', $p),
                'progress_url'  => route('reports.project-progress', $p),
            ]),
            'teams'   => $teams->map(fn ($t) => ['id' => $t->id, 'name' => $t->name])->values(),
            'filters' => $request->only('status', 'team_id'),
        ]);
    }

    public function teamReport(Request $request)
    {
        $from = Carbon::parse($request->input('from', now()->startOfMonth()->format('Y-m-d')));
        $to   = Carbon::parse($request->input('to',   now()->format('Y-m-d')));

        $members = User::where('is_active', true)
            ->withCount([
                'assignedTasks as assigned_count',
                'assignedTasks as completed_count' => fn($q) => $q->where('status', 'done'),
                'assignedTasks as overdue_count'   => fn($q) => $q->overdue(),
            ])
            ->with(['timeEntries' => fn($q) => $q->whereBetween('started_at', [$from, $to])->whereNotNull('stopped_at')])
            ->when($request->filled('team_id'), fn($q) => $q->whereHas('teams', fn($tq) => $tq->where('teams.id', $request->team_id)))
            ->orderBy('name')
            ->get()
            ->map(function ($user) {
                $user->hours_logged = round($user->timeEntries->sum('duration_seconds') / 3600, 1);
                return $user;
            });

        $teams = Team::orderBy('name')->get();

        if ($request->filled('export')) {
            $rows = [
                ['Team Report — ' . $from->format('M j, Y') . ' to ' . $to->format('M j, Y')],
                ['Generated: ' . now()->format('M j, Y H:i')],
                [],
                ['Member', 'Job Title', 'Assigned Tasks', 'Completed Tasks', 'Completion Rate', 'Hours Logged', 'Overdue Tasks'],
            ];
            foreach ($members as $m) {
                $rows[] = [
                    $m->name,
                    $m->job_title ?? $m->email,
                    $m->assigned_count,
                    $m->completed_count,
                    ($m->assigned_count > 0 ? round($m->completed_count / $m->assigned_count * 100) : 0) . '%',
                    $m->hours_logged . 'h',
                    $m->overdue_count,
                ];
            }
            $filename = 'team-report-' . $from->format('Y-m-d') . '-to-' . $to->format('Y-m-d') . '.xlsx';
            return Excel::download(new ArrayExport($rows, [1], 4), $filename);
        }

        $memberRows = $members->map(fn ($m) => [
            'id'              => $m->id,
            'name'            => $m->name,
            'avatar_url'      => $m->avatar_url,
            'job_title'       => $m->job_title ?? $m->department ?? $m->email,
            'department'      => $m->department,
            'assigned_count'  => $m->assigned_count,
            'completed_count' => $m->completed_count,
            'overdue_count'   => $m->overdue_count,
            'hours_logged'    => $m->hours_logged,
            'completion_rate' => $m->assigned_count > 0 ? round($m->completed_count / $m->assigned_count * 100) : 0,
            'show_url'        => route('users.show', $m),
            'progress_url'    => route('reports.employee-progress', $m),
        ])->values();

        $topPerformer = $memberRows->sortByDesc('completion_rate')->first();

        return Inertia::render('Reports/TeamReport', [
            'from'    => $from->format('Y-m-d'),
            'to'      => $to->format('Y-m-d'),
            'summary' => [
                'total_members'   => $memberRows->count(),
                'total_hours'     => $memberRows->sum('hours_logged'),
                'avg_completion'  => $memberRows->count() > 0 ? round($memberRows->avg('completion_rate')) : 0,
                'total_tasks_done'=> $memberRows->sum('completed_count'),
                'total_overdue'   => $memberRows->sum('overdue_count'),
                'top_performer'   => $topPerformer ? $topPerformer['name'] : null,
            ],
            'members' => $memberRows,
            'teams'   => $teams->map(fn ($t) => ['id' => $t->id, 'name' => $t->name])->values(),
            'filters' => $request->only('from', 'to', 'team_id'),
        ]);
    }

    public function leaveReport(Request $request)
    {
        $from = Carbon::parse($request->input('from', now()->startOfYear()->format('Y-m-d')));
        $to   = Carbon::parse($request->input('to',   now()->format('Y-m-d')));

        $query = LeaveRequest::with(['user', 'type', 'reviewer'])
            ->whereBetween('start_date', [$from, $to]);

        if ($request->filled('user_id'))    $query->where('user_id', $request->user_id);
        if ($request->filled('status'))     $query->where('status',  $request->status);
        if ($request->filled('type_id'))    $query->where('leave_type_id', $request->type_id);

        $summary = [
            'total'    => (clone $query)->count(),
            'approved' => (clone $query)->where('status', 'approved')->count(),
            'pending'  => (clone $query)->where('status', 'pending')->count(),
            'rejected' => (clone $query)->where('status', 'rejected')->count(),
            'days'     => (clone $query)->where('status', 'approved')->sum('days'),
        ];

        if ($request->filled('export')) {
            $leaves = (clone $query)->orderByDesc('start_date')->get();
            $rows = [
                ['Leave Report — ' . $from->format('M j, Y') . ' to ' . $to->format('M j, Y')],
                ['Generated: ' . now()->format('M j, Y H:i')],
                [],
                ['Total Requests', 'Approved', 'Pending', 'Rejected', 'Total Days Approved'],
                [$summary['total'], $summary['approved'], $summary['pending'], $summary['rejected'], $summary['days']],
                [],
                ['Employee', 'Leave Type', 'Start Date', 'End Date', 'Days', 'Status', 'Reviewed By'],
            ];
            foreach ($leaves as $l) {
                $rows[] = [
                    $l->user?->name ?? '—',
                    $l->type?->name ?? '—',
                    $l->start_date->format('Y-m-d'),
                    $l->end_date->format('Y-m-d'),
                    $l->days,
                    ucfirst($l->status),
                    $l->reviewer?->name ?? '—',
                ];
            }
            $filename = 'leave-report-' . $from->format('Y-m-d') . '-to-' . $to->format('Y-m-d') . '.xlsx';
            return Excel::download(new ArrayExport($rows, [1], 7), $filename);
        }

        $byType = (clone $query)->with('type')
            ->where('status', 'approved')
            ->get()
            ->groupBy('leave_type_id')
            ->map(fn ($items) => [
                'type'  => $items->first()->type?->name ?? '—',
                'color' => $items->first()->type?->color ?? 'slate',
                'count' => $items->count(),
                'days'  => $items->sum('days'),
            ])->values();

        $byEmployee = (clone $query)->with('user')
            ->where('status', 'approved')
            ->get()
            ->groupBy('user_id')
            ->map(fn ($items) => [
                'name'       => $items->first()->user?->name ?? '—',
                'avatar_url' => $items->first()->user?->avatar_url ?? '',
                'days'       => $items->sum('days'),
                'count'      => $items->count(),
            ])->sortByDesc('days')->values();

        $leaves    = $query->orderByDesc('start_date')->paginate(25)->withQueryString();
        $users     = User::where('is_active', true)->orderBy('name')->get();
        $leaveTypes = LeaveType::orderBy('name')->get();

        return Inertia::render('Reports/LeaveReport', [
            'from'    => $from->format('Y-m-d'),
            'to'      => $to->format('Y-m-d'),
            'summary' => $summary,
            'leaves'  => $leaves->through(fn ($l) => [
                'id'          => $l->id,
                'user_name'   => $l->user?->name ?? '—',
                'avatar_url'  => $l->user?->avatar_url ?? '',
                'type'        => $l->type?->name ?? '—',
                'type_color'  => $l->type?->color ?? 'slate',
                'days'        => $l->days,
                'date_range'  => $l->date_range,
                'start_date'  => $l->start_date->format('M j, Y'),
                'end_date'    => $l->end_date->format('M j, Y'),
                'reason'      => $l->reason,
                'status'      => $l->status,
                'status_label'=> ucfirst($l->status),
                'reviewer'    => $l->reviewer?->name,
                'reviewed_at' => $l->reviewed_at?->diffForHumans(),
            ]),
            'by_type'     => $byType,
            'by_employee' => $byEmployee,
            'users'       => $users->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values(),
            'leave_types' => $leaveTypes->map(fn ($t) => ['id' => $t->id, 'name' => $t->name])->values(),
            'filters'     => $request->only('from', 'to', 'user_id', 'status', 'type_id'),
            'export_url'  => route('reports.leave'),
        ]);
    }

    public function expenseReport(Request $request)
    {
        $from = Carbon::parse($request->input('from', now()->startOfYear()->format('Y-m-d')));
        $to   = Carbon::parse($request->input('to',   now()->format('Y-m-d')));

        $query = Expense::with(['user', 'reviewer'])
            ->whereBetween('expense_date', [$from, $to]);

        if ($request->filled('user_id'))  $query->where('user_id',  $request->user_id);
        if ($request->filled('status'))   $query->where('status',   $request->status);
        if ($request->filled('category')) $query->where('category', $request->category);

        $summary = [
            'total_count' => (clone $query)->count(),
            'approved'    => (clone $query)->where('status', 'approved')->count(),
            'pending'     => (clone $query)->where('status', 'pending')->count(),
            'rejected'    => (clone $query)->where('status', 'rejected')->count(),
            'total_amount'=> (clone $query)->where('status', 'approved')->sum('amount'),
            'by_category' => (clone $query)->where('status', 'approved')
                ->selectRaw('category, sum(amount) as total')
                ->groupBy('category')->orderByDesc('total')->get(),
        ];

        if ($request->filled('export')) {
            $expenses = (clone $query)->orderByDesc('expense_date')->get();
            $rows = [
                ['Expense Report — ' . $from->format('M j, Y') . ' to ' . $to->format('M j, Y')],
                ['Generated: ' . now()->format('M j, Y H:i')],
                [],
                ['Total', 'Approved', 'Pending', 'Rejected', 'Total Approved Amount'],
                [$summary['total_count'], $summary['approved'], $summary['pending'], $summary['rejected'], number_format($summary['total_amount'], 2)],
                [],
                ['Employee', 'Category', 'Amount', 'Date', 'Description', 'Status', 'Reviewed By'],
            ];
            foreach ($expenses as $e) {
                $rows[] = [
                    $e->user?->name ?? '—',
                    $e->category,
                    number_format($e->amount, 2),
                    $e->expense_date->format('Y-m-d'),
                    $e->description,
                    ucfirst($e->status),
                    $e->reviewer?->name ?? '—',
                ];
            }
            $filename = 'expense-report-' . $from->format('Y-m-d') . '-to-' . $to->format('Y-m-d') . '.xlsx';
            return Excel::download(new ArrayExport($rows, [1], 7), $filename);
        }

        $byEmployee = (clone $query)->with('user')
            ->where('status', 'approved')
            ->get()
            ->groupBy('user_id')
            ->map(fn ($items) => [
                'name'       => $items->first()->user?->name ?? '—',
                'avatar_url' => $items->first()->user?->avatar_url ?? '',
                'total'      => number_format($items->sum('amount'), 2),
                'count'      => $items->count(),
            ])->sortByDesc(fn ($r) => (float) str_replace(',', '', $r['total']))->values();

        $expenses   = $query->orderByDesc('expense_date')->paginate(25)->withQueryString();
        $users      = User::where('is_active', true)->orderBy('name')->get();
        $categories = Expense::CATEGORIES;

        $catMax = $summary['by_category']->max(fn ($r) => (float) $r->total) ?: 1;

        return Inertia::render('Reports/ExpenseReport', [
            'from'    => $from->format('Y-m-d'),
            'to'      => $to->format('Y-m-d'),
            'summary' => array_merge($summary, [
                'total_amount_fmt' => number_format($summary['total_amount'], 2),
                'by_category' => $summary['by_category']->map(fn ($r) => [
                    'category' => $r->category,
                    'total'    => number_format($r->total, 2),
                    'raw'      => (float) $r->total,
                    'pct'      => round($r->total / $catMax * 100),
                ])->values(),
            ]),
            'by_employee' => $byEmployee,
            'expenses' => $expenses->through(fn ($e) => [
                'id'          => $e->id,
                'user_name'   => $e->user?->name ?? '—',
                'avatar_url'  => $e->user?->avatar_url ?? '',
                'title'       => $e->title ?? $e->description ?? '—',
                'category'    => $e->category,
                'amount'      => number_format($e->amount, 2),
                'expense_date'=> $e->expense_date->format('M j, Y'),
                'description' => $e->description,
                'status'      => $e->status,
                'status_label'=> ucfirst($e->status),
                'reviewer'    => $e->reviewer?->name,
            ]),
            'users'      => $users->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values(),
            'categories' => is_array($categories) ? array_keys($categories) : (is_object($categories) ? array_keys($categories->toArray()) : []),
            'filters'    => $request->only('from', 'to', 'user_id', 'status', 'category'),
            'export_url' => route('reports.expenses'),
        ]);
    }

    public function attendanceReport(Request $request)
    {
        $tz   = $request->user()->timezone ?: config('app.timezone');
        $from = $request->filled('from') ? Carbon::parse($request->input('from'), $tz)->startOfDay() : now($tz)->startOfMonth()->startOfDay();
        $to   = $request->filled('to')   ? Carbon::parse($request->input('to'), $tz)->endOfDay()     : now($tz)->endOfDay();

        $users = User::active()->orderBy('name')->get();

        $records = Attendance::whereBetween('work_date', [$from->toDateString(), $to->toDateString()])
            ->get()
            ->groupBy('user_id');

        $workingDays = $this->workingDaysBetween($from, $to);

        $rows = $users->map(function (User $user) use ($records, $workingDays, $tz) {
            $userRecs  = $records->get($user->id, collect());
            $byDay     = $userRecs->groupBy(fn ($a) => $a->work_date->toDateString());
            $totalMins = $userRecs->sum('duration_minutes');
            $daysPresent = $byDay->count();

            $clockInMins = $userRecs->map(fn ($a) => $a->clock_in_at->setTimezone($tz)->hour * 60 + $a->clock_in_at->setTimezone($tz)->minute);
            $avgIn  = $clockInMins->count() ? (int) round($clockInMins->avg()) : null;

            $clockOutMins = $userRecs->whereNotNull('clock_out_at')
                ->map(fn ($a) => $a->clock_out_at->setTimezone($tz)->hour * 60 + $a->clock_out_at->setTimezone($tz)->minute);
            $avgOut = $clockOutMins->count() ? (int) round($clockOutMins->avg()) : null;

            return [
                'user_id'        => $user->id,
                'user_name'      => $user->name,
                'avatar_url'     => $user->avatar_url,
                'days_present'   => $daysPresent,
                'working_days'   => $workingDays,
                'attendance_pct' => $workingDays ? (int) round($daysPresent / $workingDays * 100) : 0,
                'total_minutes'  => $totalMins,
                'total_hours'    => round($totalMins / 60, 1),
                'avg_minutes'    => $daysPresent ? (int) round($totalMins / $daysPresent) : 0,
                'avg_clock_in'   => $avgIn  !== null ? sprintf('%02d:%02d', intdiv($avgIn, 60), $avgIn % 60) : '—',
                'avg_clock_out'  => $avgOut !== null ? sprintf('%02d:%02d', intdiv($avgOut, 60), $avgOut % 60) : '—',
                'progress_url'   => route('reports.employee-progress', $user->id),
            ];
        });

        if ($request->filled('user_id')) {
            $rows = $rows->where('user_id', $request->integer('user_id'));
        }

        $rows = $rows->sortByDesc('days_present')->values();

        $summary = [
            'total_members'      => $rows->count(),
            'avg_attendance_pct' => $rows->count() ? (int) round($rows->avg('attendance_pct')) : 0,
            'total_hours'        => round($rows->sum('total_minutes') / 60, 1),
            'perfect_attendance' => $rows->where('attendance_pct', 100)->count(),
        ];

        if ($request->filled('export')) {
            $exRows = [
                ['Attendance Report — ' . $from->toDateString() . ' to ' . $to->toDateString()],
                ['Generated: ' . now()->format('M j, Y H:i') . '  |  Working Days: ' . $workingDays],
                [],
                ['Member', 'Days Present', 'Working Days', 'Attendance %', 'Total Hours', 'Avg Hours/Day', 'Avg Clock In', 'Avg Clock Out'],
            ];
            foreach ($rows as $r) {
                $exRows[] = [
                    $r['user_name'],
                    $r['days_present'],
                    $r['working_days'],
                    $r['attendance_pct'] . '%',
                    $r['total_hours'] . 'h',
                    $r['days_present'] > 0 ? round($r['avg_minutes'] / 60, 1) . 'h' : '—',
                    $r['avg_clock_in'],
                    $r['avg_clock_out'],
                ];
            }
            $filename = 'attendance-report-' . $from->toDateString() . '-to-' . $to->toDateString() . '.xlsx';
            return Excel::download(new ArrayExport($exRows, [1], 4), $filename);
        }

        return Inertia::render('Reports/AttendanceReport', [
            'rows'         => $rows,
            'summary'      => $summary,
            'working_days' => $workingDays,
            'from'         => $from->toDateString(),
            'to'           => $to->toDateString(),
            'users'        => $users->map(fn ($u) => ['id' => $u->id, 'name' => $u->name]),
            'filters'      => $request->only(['from', 'to', 'user_id']),
        ]);
    }

    // -------------------------------------------------------------------------
    // Employee Progress
    // -------------------------------------------------------------------------

    public function employeeIndex(Request $request)
    {
        $users = User::where('is_active', true)->orderBy('name')->get();

        return Inertia::render('Reports/EmployeeIndex', [
            'users' => $users->map(fn ($u) => [
                'id'        => $u->id,
                'name'      => $u->name,
                'avatar_url'=> $u->avatar_url,
                'job_title' => $u->job_title ?? $u->department,
                'show_url'  => route('reports.employee-progress', $u),
            ])->values(),
        ]);
    }

    public function employeeProgress(Request $request, User $user)
    {
        $from = Carbon::parse($request->input('from', now()->startOfMonth()->format('Y-m-d')));
        $to   = Carbon::parse($request->input('to',   now()->format('Y-m-d')));
        $tz   = $user->timezone ?: config('app.timezone');

        // ── Time entries ──────────────────────────────────────────────────────
        $entries = TimeEntry::with(['task.project'])
            ->where('user_id', $user->id)
            ->whereNotNull('stopped_at')
            ->whereBetween('started_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->orderBy('started_at')
            ->get();

        $totalHours = round($entries->sum('duration_seconds') / 3600, 1);
        $days       = $from->diffInDays($to) + 1;

        $hoursByDay = $entries
            ->groupBy(fn ($e) => $e->started_at->format('Y-m-d'))
            ->map(fn ($day) => round($day->sum('duration_seconds') / 3600, 2))
            ->sortKeys();

        // ── Tasks from time entries ───────────────────────────────────────────
        $mergedTasks = $entries
            ->filter(fn ($e) => $e->task_id)
            ->groupBy('task_id')
            ->map(function ($taskEntries) {
                $task = $taskEntries->first()->task;
                return [
                    'task_id'          => $task->id,
                    'title'            => $task->title,
                    'ticket_number'    => $task->ticket_number,
                    'project_name'     => $task->project?->name ?? '—',
                    'project_color'    => $task->project?->color ?? '#6366f1',
                    'status'           => $task->status,
                    'estimated_hours'  => $task->estimated_hours ? round($task->estimated_hours, 1) : null,
                    'time_entry_hours' => round($taskEntries->sum('duration_seconds') / 3600, 2),
                    'report_hours'     => 0.0,
                    'hours_logged'     => round($taskEntries->sum('duration_seconds') / 3600, 2),
                    'entry_count'      => $taskEntries->count(),
                    'show_url'         => route('projects.tasks.show', $task),
                    'source'           => 'time_entries',
                ];
            });

        // ── Tasks from daily reports (merge in) ───────────────────────────────
        $reportTaskRows = \App\Models\DailyReportTask::with(['task.project'])
            ->whereHas('dailyReport', fn ($q) => $q->where('user_id', $user->id)->whereBetween('report_date', [$from, $to]))
            ->whereNotNull('task_id')
            ->get();

        foreach ($reportTaskRows->groupBy('task_id') as $taskId => $items) {
            $reportHours = round($items->sum('hours_spent'), 2);
            if (isset($mergedTasks[$taskId])) {
                $mergedTasks[$taskId]['report_hours']  = $reportHours;
                $mergedTasks[$taskId]['hours_logged'] += $reportHours;
                $mergedTasks[$taskId]['source']        = 'both';
            } else {
                $task = $items->first()->task;
                if (!$task) continue;
                $mergedTasks[$taskId] = [
                    'task_id'          => $task->id,
                    'title'            => $task->title,
                    'ticket_number'    => $task->ticket_number,
                    'project_name'     => $task->project?->name ?? '—',
                    'project_color'    => $task->project?->color ?? '#6366f1',
                    'status'           => $task->status,
                    'estimated_hours'  => $task->estimated_hours ? round($task->estimated_hours, 1) : null,
                    'time_entry_hours' => 0.0,
                    'report_hours'     => $reportHours,
                    'hours_logged'     => $reportHours,
                    'entry_count'      => $items->count(),
                    'show_url'         => route('projects.tasks.show', $task),
                    'source'           => 'daily_reports',
                ];
            }
        }

        // Free-text report tasks (no linked task)
        $freeTextTasks = \App\Models\DailyReportTask::with('dailyReport')
            ->whereHas('dailyReport', fn ($q) => $q->where('user_id', $user->id)->whereBetween('report_date', [$from, $to]))
            ->whereNull('task_id')
            ->whereNotNull('task_description')
            ->get()
            ->map(fn ($rt) => [
                'task_id'          => null,
                'title'            => $rt->task_description,
                'ticket_number'    => null,
                'project_name'     => '—',
                'project_color'    => '#94a3b8',
                'status'           => null,
                'estimated_hours'  => null,
                'time_entry_hours' => 0.0,
                'report_hours'     => $rt->hours_spent ?? 0,
                'hours_logged'     => $rt->hours_spent ?? 0,
                'entry_count'      => 1,
                'show_url'         => null,
                'source'           => 'daily_reports',
                'report_date'      => $rt->dailyReport?->report_date->format('M j'),
            ]);

        $allTasks = $mergedTasks->sortByDesc('hours_logged')->values()->merge($freeTextTasks);

        // ── Daily reports ─────────────────────────────────────────────────────
        $dailyReports = DailyReport::with('reportTasks.task.project')
            ->where('user_id', $user->id)
            ->whereBetween('report_date', [$from, $to])
            ->orderByDesc('report_date')
            ->get()
            ->map(fn ($r) => [
                'id'          => $r->id,
                'date'        => $r->report_date->format('D, M j'),
                'total_hours' => $r->total_hours,
                'task_count'  => $r->reportTasks->count(),
                'summary'     => $r->summary,
                'blockers'    => $r->blockers,
                'show_url'    => route('daily-reports.show', $r),
                'tasks'       => $r->reportTasks->map(fn ($rt) => [
                    'title'      => $rt->task?->title ?? $rt->task_description,
                    'hours'      => $rt->hours_spent,
                    'status'     => $rt->status_update,
                    'is_blocked' => $rt->is_blocked,
                ])->values(),
            ]);

        // ── Leave requests ────────────────────────────────────────────────────
        $leaves = LeaveRequest::with(['type', 'reviewer'])
            ->where('user_id', $user->id)
            ->where(fn ($q) => $q->whereBetween('start_date', [$from, $to])->orWhereBetween('end_date', [$from, $to]))
            ->orderByDesc('start_date')
            ->get()
            ->map(fn ($l) => [
                'id'         => $l->id,
                'type'       => $l->type?->name ?? '—',
                'type_color' => $l->type?->color ?? 'slate',
                'start_date' => $l->start_date->format('M j, Y'),
                'end_date'   => $l->end_date->format('M j, Y'),
                'days'       => $l->days,
                'reason'     => $l->reason,
                'status'     => $l->status,
                'reviewer'   => $l->reviewer?->name,
            ]);

        // ── Expenses ──────────────────────────────────────────────────────────
        $expenses = Expense::with('reviewer')
            ->where('user_id', $user->id)
            ->whereBetween('expense_date', [$from, $to])
            ->orderByDesc('expense_date')
            ->get()
            ->map(fn ($e) => [
                'id'           => $e->id,
                'title'        => $e->title ?? $e->description,
                'category'     => $e->category,
                'amount'       => number_format($e->amount, 2),
                'amount_raw'   => (float) $e->amount,
                'expense_date' => $e->expense_date->format('M j, Y'),
                'description'  => $e->description,
                'status'       => $e->status,
                'reviewer'     => $e->reviewer?->name,
            ]);

        // ── Attendance ────────────────────────────────────────────────────────
        $attendanceRecords = Attendance::where('user_id', $user->id)
            ->whereBetween('work_date', [$from->toDateString(), $to->toDateString()])
            ->orderByDesc('work_date')
            ->get()
            ->map(fn ($a) => [
                'date'      => $a->work_date->format('D, M j'),
                'clock_in'  => $a->clock_in_at->setTimezone($tz)->format('H:i'),
                'clock_out' => $a->clock_out_at?->setTimezone($tz)->format('H:i') ?? '—',
                'duration'  => $a->duration_formatted,
                'hours'     => round($a->duration_minutes / 60, 1),
                'source'    => $a->source,
            ]);

        $workingDays   = $this->workingDaysBetween($from, $to);
        $daysPresent   = $attendanceRecords->count();
        $attendancePct = $workingDays > 0 ? round($daysPresent / $workingDays * 100) : 0;

        $approvedLeavedays   = $leaves->where('status', 'approved')->sum('days');
        $approvedExpenseTotal = $expenses->where('status', 'approved')->sum('amount_raw');

        return Inertia::render('Reports/EmployeeProgress', [
            'employee' => [
                'id'         => $user->id,
                'name'       => $user->name,
                'avatar_url' => $user->avatar_url,
                'job_title'  => $user->job_title ?? $user->department,
                'email'      => $user->email,
                'department' => $user->department,
            ],
            'from'    => $from->format('Y-m-d'),
            'to'      => $to->format('Y-m-d'),
            'summary' => [
                'total_hours'          => $totalHours,
                'task_count'           => $allTasks->whereNotNull('task_id')->count(),
                'avg_per_day'          => $days > 0 ? round($totalHours / $days, 1) : 0,
                'reports_count'        => $dailyReports->count(),
                'manual_hours'         => round($entries->whereNull('task_id')->sum('duration_seconds') / 3600, 2),
                'days_present'         => $daysPresent,
                'working_days'         => $workingDays,
                'attendance_pct'       => $attendancePct,
                'attendance_hours'     => round($attendanceRecords->sum('hours'), 1),
                'leave_days_approved'  => $approvedLeavedays,
                'leave_pending'        => $leaves->where('status', 'pending')->count(),
                'expense_total'        => number_format($approvedExpenseTotal, 2),
                'expense_pending'      => $expenses->where('status', 'pending')->count(),
            ],
            'hours_by_day'  => $hoursByDay,
            'tasks'         => $allTasks,
            'daily_reports' => $dailyReports,
            'leaves'        => $leaves->values(),
            'expenses'      => $expenses->values(),
            'attendance'    => $attendanceRecords->values(),
            'users'         => User::where('is_active', true)->orderBy('name')
                ->get()->map(fn ($u) => [
                    'id'       => $u->id,
                    'name'     => $u->name,
                    'show_url' => route('reports.employee-progress', $u),
                ])->values(),
        ]);
    }

    // -------------------------------------------------------------------------
    // Project Progress
    // -------------------------------------------------------------------------

    public function projectProgress(Request $request, Project $project)
    {
        $from = Carbon::parse($request->input('from', $project->start_date?->format('Y-m-d') ?? now()->startOfMonth()->format('Y-m-d')));
        $to   = Carbon::parse($request->input('to',   now()->format('Y-m-d')));

        $project->load(['team', 'owner', 'members']);

        // All tasks for this project
        $tasks = Task::with(['assignees', 'subtasks', 'timeEntries' => fn ($q) => $q->whereNotNull('stopped_at')
                ->whereBetween('started_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ])
            ->where('project_id', $project->id)
            ->whereNull('parent_id')
            ->get();

        $taskRows = $tasks->map(function ($task) {
            $taskHours = round($task->timeEntries->sum('duration_seconds') / 3600, 2);
            $byMember  = $task->timeEntries->groupBy('user_id')
                ->map(fn ($e) => round($e->sum('duration_seconds') / 3600, 2));

            return [
                'id'              => $task->id,
                'title'           => $task->title,
                'ticket_number'   => $task->ticket_number,
                'status'          => $task->status,
                'priority'        => $task->priority,
                'type'            => $task->type ?? 'task',
                'estimated_hours' => $task->estimated_hours ? round($task->estimated_hours, 1) : null,
                'hours_logged'    => $taskHours,
                'burn_pct'        => $task->estimated_hours > 0 ? min(200, round($taskHours / $task->estimated_hours * 100)) : null,
                'due_date'        => $task->due_date?->format('M j, Y'),
                'is_overdue'      => $task->due_date && $task->due_date->isPast() && $task->status !== 'done',
                'subtask_count'   => $task->subtasks->count(),
                'assignees'       => $task->assignees->map(fn ($u) => [
                    'id'          => $u->id,
                    'name'        => $u->name,
                    'avatar_url'  => $u->avatar_url,
                    'hours'       => $byMember[$u->id] ?? 0,
                    'progress_url'=> route('reports.employee-progress', $u),
                ])->values(),
                'show_url'        => route('projects.tasks.show', $task),
            ];
        })->sortByDesc('hours_logged')->values();

        $allEntries = TimeEntry::with('user')
            ->where('project_id', $project->id)
            ->whereNotNull('stopped_at')
            ->whereBetween('started_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->get();

        $totalHours     = round($allEntries->sum('duration_seconds') / 3600, 1);
        $estimatedTotal = round($tasks->whereNotNull('estimated_hours')->sum('estimated_hours'), 1);
        $burnRate       = $estimatedTotal > 0 ? min(200, round($totalHours / $estimatedTotal * 100)) : null;

        $hoursByDay = $allEntries
            ->groupBy(fn ($e) => $e->started_at->format('Y-m-d'))
            ->map(fn ($day) => round($day->sum('duration_seconds') / 3600, 2))
            ->sortKeys();

        $byMember = $allEntries->groupBy('user_id')
            ->map(fn ($entries) => [
                'user_id'      => $entries->first()->user_id,
                'name'         => $entries->first()->user?->name ?? 'Unknown',
                'avatar_url'   => $entries->first()->user?->avatar_url ?? '',
                'hours'        => round($entries->sum('duration_seconds') / 3600, 2),
                'progress_url' => route('reports.employee-progress', $entries->first()->user_id),
            ])
            ->sortByDesc('hours')->values();

        $statusCounts = [
            'todo'        => $tasks->where('status', 'todo')->count(),
            'in_progress' => $tasks->whereIn('status', ['in_progress', 'in_review', 'qa_testing'])->count(),
            'done'        => $tasks->where('status', 'done')->count(),
        ];

        $priorityCounts = [
            'critical' => $tasks->where('priority', 'critical')->count(),
            'high'     => $tasks->where('priority', 'high')->count(),
            'medium'   => $tasks->where('priority', 'medium')->count(),
            'low'      => $tasks->where('priority', 'low')->count(),
        ];

        $overdueTasks = $tasks->filter(fn ($t) => $t->due_date && $t->due_date->isPast() && $t->status !== 'done')->count();

        // Budget usage: estimated cost from hours (no billing rate, so just hours vs budget for reference)
        $budgetUsed    = $project->budget ? min((float)$project->budget, round($totalHours * 50, 2)) : null;
        $budgetRemain  = $project->budget ? max(0, (float)$project->budget - ($budgetUsed ?? 0)) : null;

        return Inertia::render('Reports/ProjectProgress', [
            'project' => [
                'id'           => $project->id,
                'name'         => $project->name,
                'description'  => $project->description,
                'color'        => $project->color ?? '#6366f1',
                'status'       => $project->status,
                'priority'     => $project->priority,
                'start_date'   => $project->start_date?->format('M j, Y'),
                'due_date'     => $project->due_date?->format('M j, Y'),
                'is_overdue'   => $project->due_date && $project->due_date->isPast() && $project->status !== 'completed',
                'days_until_due' => $project->due_date ? now()->diffInDays($project->due_date, false) : null,
                'budget'       => $project->budget ? number_format($project->budget, 2) : null,
                'budget_used'  => $budgetUsed ? number_format($budgetUsed, 2) : null,
                'budget_remain'=> $budgetRemain ? number_format($budgetRemain, 2) : null,
                'team_name'    => $project->team?->name,
                'owner_name'   => $project->owner?->name,
                'owner_avatar' => $project->owner?->avatar_url,
                'members'      => $project->members->map(fn ($u) => [
                    'id'          => $u->id,
                    'name'        => $u->name,
                    'avatar_url'  => $u->avatar_url,
                    'role'        => $u->pivot->role ?? 'member',
                    'progress_url'=> route('reports.employee-progress', $u),
                ])->values(),
                'show_url'     => route('projects.show', $project),
            ],
            'from'    => $from->format('Y-m-d'),
            'to'      => $to->format('Y-m-d'),
            'summary' => [
                'total_hours'       => $totalHours,
                'estimated_hours'   => $estimatedTotal,
                'burn_rate'         => $burnRate,
                'tasks_total'       => $tasks->count(),
                'tasks_done'        => $statusCounts['done'],
                'tasks_in_progress' => $statusCounts['in_progress'],
                'tasks_todo'        => $statusCounts['todo'],
                'overdue_tasks'     => $overdueTasks,
                'completion_pct'    => $tasks->count() > 0 ? round($statusCounts['done'] / $tasks->count() * 100) : 0,
                'subtasks_total'    => $tasks->sum(fn ($t) => $t->subtasks->count()),
                'members_active'    => $byMember->count(),
                'priority_counts'   => $priorityCounts,
            ],
            'tasks'        => $taskRows,
            'hours_by_day' => $hoursByDay,
            'by_member'    => $byMember,
            'projects'     => Project::orderBy('name')->get()->map(fn ($p) => [
                'id'       => $p->id,
                'name'     => $p->name,
                'show_url' => route('reports.project-progress', $p),
            ])->values(),
        ]);
    }

    // -------------------------------------------------------------------------
    // Employee Progress — export
    // -------------------------------------------------------------------------

    public function employeeProgressExport(Request $request, User $user)
    {
        $from = Carbon::parse($request->input('from', now()->startOfMonth()->format('Y-m-d')));
        $to   = Carbon::parse($request->input('to',   now()->format('Y-m-d')));

        $entries = TimeEntry::with(['task.project'])
            ->where('user_id', $user->id)
            ->whereNotNull('stopped_at')
            ->whereBetween('started_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->orderBy('started_at')
            ->get();

        $totalHours   = round($entries->sum('duration_seconds') / 3600, 1);
        $days         = $from->diffInDays($to) + 1;
        $taskCount    = $entries->filter(fn ($e) => $e->task_id)->groupBy('task_id')->count();
        $reportsCount = DailyReport::where('user_id', $user->id)->whereBetween('report_date', [$from, $to])->count();

        $rows = [
            ['Employee Progress — ' . $user->name],
            ['Period: ' . $from->format('M j, Y') . ' to ' . $to->format('M j, Y') . '   |   Generated: ' . now()->format('M j, Y H:i')],
            [],
            ['Total Hours', 'Tasks Worked On', 'Avg Hours / Day', 'Daily Reports Submitted'],
            [$totalHours . 'h', $taskCount, ($days > 0 ? round($totalHours / $days, 1) : 0) . 'h', $reportsCount],
            [],
            ['Hours by Day'],
            ['Date', 'Hours'],
        ];

        $byDay = $entries->groupBy(fn ($e) => $e->started_at->format('Y-m-d'))->sortKeys();
        foreach ($byDay as $date => $dayEntries) {
            $rows[] = [$date, round($dayEntries->sum('duration_seconds') / 3600, 2)];
        }

        $rows[] = [];
        $rows[] = ['Tasks Worked On'];
        $rows[] = ['Ticket', 'Task', 'Project', 'Status', 'Estimated Hours', 'Hours Logged'];

        $taskSectionStart = count($rows);
        $byTask = $entries->filter(fn ($e) => $e->task_id)->groupBy('task_id')->sortByDesc(fn ($g) => $g->sum('duration_seconds'));
        foreach ($byTask as $taskEntries) {
            $task   = $taskEntries->first()->task;
            $rows[] = [
                $task->ticket_number ?? '',
                $task->title,
                $task->project?->name ?? '—',
                ucfirst(str_replace('_', ' ', $task->status)),
                $task->estimated_hours ? round($task->estimated_hours, 1) : '',
                round($taskEntries->sum('duration_seconds') / 3600, 2),
            ];
        }

        $filename = 'employee-progress-' . str($user->name)->slug() . '-' . $from->format('Y-m-d') . '.xlsx';
        return Excel::download(new ArrayExport($rows, [1, 7, count($rows) - $byTask->count()], 8), $filename);
    }

    // -------------------------------------------------------------------------
    // Project Progress — export
    // -------------------------------------------------------------------------

    public function projectProgressExport(Request $request, Project $project)
    {
        $from = Carbon::parse($request->input('from', $project->start_date?->format('Y-m-d') ?? now()->startOfMonth()->format('Y-m-d')));
        $to   = Carbon::parse($request->input('to',   now()->format('Y-m-d')));

        $tasks = Task::with(['assignees', 'timeEntries' => fn ($q) => $q->whereNotNull('stopped_at')
                ->whereBetween('started_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])])
            ->where('project_id', $project->id)->whereNull('parent_id')->get();

        $allEntries     = TimeEntry::with('user')->where('project_id', $project->id)->whereNotNull('stopped_at')
            ->whereBetween('started_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])->get();

        $totalHours     = round($allEntries->sum('duration_seconds') / 3600, 1);
        $estimatedTotal = round($tasks->whereNotNull('estimated_hours')->sum('estimated_hours'), 1);
        $burnRate       = $estimatedTotal > 0 ? min(200, round($totalHours / $estimatedTotal * 100)) . '%' : '—';
        $done           = $tasks->where('status', 'done')->count();
        $completionPct  = $tasks->count() > 0 ? round($done / $tasks->count() * 100) : 0;

        $rows = [
            ['Project Progress — ' . $project->name],
            ['Period: ' . $from->format('M j, Y') . ' to ' . $to->format('M j, Y') . '   |   Generated: ' . now()->format('M j, Y H:i')],
            [],
            ['Hours Logged', 'Estimated Hours', 'Burn Rate', 'Tasks Done', 'Task Completion'],
            [$totalHours . 'h', $estimatedTotal ? $estimatedTotal . 'h' : '—', $burnRate, $done . '/' . $tasks->count(), $completionPct . '%'],
            [],
            ['Hours by Day'],
            ['Date', 'Hours'],
        ];

        $byDay = $allEntries->groupBy(fn ($e) => $e->started_at->format('Y-m-d'))->sortKeys();
        foreach ($byDay as $date => $dayEntries) {
            $rows[] = [$date, round($dayEntries->sum('duration_seconds') / 3600, 2)];
        }

        $rows[] = [];
        $rows[] = ['Hours by Member'];
        $rows[] = ['Member', 'Hours'];
        $byMember = $allEntries->groupBy('user_id')
            ->map(fn ($e) => [$e->first()->user?->name ?? 'Unknown', round($e->sum('duration_seconds') / 3600, 2)])
            ->sortByDesc(fn ($r) => $r[1]);
        foreach ($byMember as $row) {
            $rows[] = $row;
        }

        $rows[] = [];
        $rows[] = ['Tasks'];
        $rows[] = ['Ticket', 'Task', 'Status', 'Assignees', 'Estimated Hours', 'Hours Logged', 'Burn %'];
        foreach ($tasks->sortByDesc(fn ($t) => $t->timeEntries->sum('duration_seconds')) as $task) {
            $taskHours = round($task->timeEntries->sum('duration_seconds') / 3600, 2);
            $burn      = $task->estimated_hours > 0 ? min(200, round($taskHours / $task->estimated_hours * 100)) . '%' : '—';
            $rows[]    = [
                $task->ticket_number ?? '',
                $task->title,
                ucfirst(str_replace('_', ' ', $task->status)),
                $task->assignees->pluck('name')->join(', '),
                $task->estimated_hours ? round($task->estimated_hours, 1) : '',
                $taskHours,
                $burn,
            ];
        }

        $filename = 'project-progress-' . str($project->name)->slug() . '-' . $from->format('Y-m-d') . '.xlsx';
        return Excel::download(new ArrayExport($rows, [1, 7]), $filename);
    }

    private function workingDaysBetween(Carbon $from, Carbon $to): int
    {
        $days    = 0;
        $current = $from->copy()->startOfDay();
        while ($current->lte($to)) {
            if ($current->isWeekday()) $days++;
            $current->addDay();
        }
        return $days;
    }
}
