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
use App\Services\ReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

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
            $entries = $query->orderByDesc('started_at')->get();
            $data    = ['entries' => $entries, 'from' => $from, 'to' => $to];
            $path    = $this->reportService->exportToPdf('reports.time-report', $data);
            return response()->download($path)->deleteFileAfterSend();
        }

        // Aggregate in DB — avoids loading all rows into memory
        $summary = [
            'total_hours'    => round((clone $query)->sum('duration_seconds') / 3600, 1),
            'billable_hours' => round((clone $query)->where('is_billable', true)->sum('duration_seconds') / 3600, 1),
            'entry_count'    => (clone $query)->count(),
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
            'entries'  => $entries->through(fn ($e) => [
                'id'               => $e->id,
                'date'             => $e->started_at->format('M j'),
                'user_name'        => $e->user?->name ?? '—',
                'user_avatar'      => $e->user?->avatar_url ?? '',
                'project'          => $e->project?->name ?? '—',
                'task'             => $e->task?->title ?? 'Manual entry',
                'duration'         => $e->duration_formatted ?? '',
                'is_billable'      => $e->is_billable,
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

        return Inertia::render('Reports/TeamReport', [
            'from'    => $from->format('Y-m-d'),
            'to'      => $to->format('Y-m-d'),
            'members' => $members->map(fn ($m) => [
                'id'              => $m->id,
                'name'            => $m->name,
                'avatar_url'      => $m->avatar_url,
                'job_title'       => $m->job_title ?? $m->email,
                'assigned_count'  => $m->assigned_count,
                'completed_count' => $m->completed_count,
                'overdue_count'   => $m->overdue_count,
                'hours_logged'    => $m->hours_logged,
                'completion_rate' => $m->assigned_count > 0 ? round($m->completed_count / $m->assigned_count * 100) : 0,
                'show_url'        => route('users.show', $m),
            ])->values(),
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
            $data   = compact('leaves', 'summary', 'from', 'to');
            $path   = $this->reportService->exportToPdf('reports.pdf.leave', $data);
            return response()->download($path, 'leave-report-'.$from->format('Y-m-d').'.pdf')->deleteFileAfterSend();
        }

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
                'status'      => $l->status,
                'status_label'=> ucfirst($l->status),
                'reviewer'    => $l->reviewer?->name,
                'reviewed_at' => $l->reviewed_at?->diffForHumans(),
            ]),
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
            $data     = compact('expenses', 'summary', 'from', 'to');
            $path     = $this->reportService->exportToPdf('reports.pdf.expense', $data);
            return response()->download($path, 'expense-report-'.$from->format('Y-m-d').'.pdf')->deleteFileAfterSend();
        }

        $expenses   = $query->orderByDesc('expense_date')->paginate(25)->withQueryString();
        $users      = User::where('is_active', true)->orderBy('name')->get();
        $categories = Expense::CATEGORIES;

        return Inertia::render('Reports/ExpenseReport', [
            'from'    => $from->format('Y-m-d'),
            'to'      => $to->format('Y-m-d'),
            'summary' => array_merge($summary, [
                'by_category' => $summary['by_category']->map(fn ($r) => [
                    'category' => $r->category,
                    'total'    => number_format($r->total, 2),
                ])->values(),
            ]),
            'expenses' => $expenses->through(fn ($e) => [
                'id'          => $e->id,
                'user_name'   => $e->user?->name ?? '—',
                'avatar_url'  => $e->user?->avatar_url ?? '',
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

        // Time entries in range
        $entries = TimeEntry::with(['task.project'])
            ->where('user_id', $user->id)
            ->whereNotNull('stopped_at')
            ->whereBetween('started_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->orderBy('started_at')
            ->get();

        // Summary
        $totalSeconds = $entries->sum('duration_seconds');
        $totalHours   = round($totalSeconds / 3600, 1);
        $days         = $from->diffInDays($to) + 1;

        // Hours by day (chart data)
        $hoursByDay = $entries
            ->groupBy(fn ($e) => $e->started_at->format('Y-m-d'))
            ->map(fn ($day) => round($day->sum('duration_seconds') / 3600, 2))
            ->sortKeys();

        // Tasks worked on (grouped by task)
        $byTask = $entries
            ->filter(fn ($e) => $e->task_id)
            ->groupBy('task_id')
            ->map(function ($taskEntries) {
                $task = $taskEntries->first()->task;
                return [
                    'task_id'         => $task->id,
                    'title'           => $task->title,
                    'ticket_number'   => $task->ticket_number,
                    'project_name'    => $task->project?->name ?? '—',
                    'project_color'   => $task->project?->color ?? '#6366f1',
                    'status'          => $task->status,
                    'estimated_hours' => $task->estimated_hours ? round($task->estimated_hours, 1) : null,
                    'hours_logged'    => round($taskEntries->sum('duration_seconds') / 3600, 2),
                    'entry_count'     => $taskEntries->count(),
                    'show_url'        => route('projects.tasks.show', $task),
                ];
            })
            ->sortByDesc('hours_logged')
            ->values();

        // Manual (no task) entries
        $manualHours = round($entries->whereNull('task_id')->sum('duration_seconds') / 3600, 2);

        // Daily reports in range
        $dailyReports = DailyReport::with('reportTasks')
            ->where('user_id', $user->id)
            ->whereBetween('report_date', [$from, $to])
            ->orderByDesc('report_date')
            ->get()
            ->map(fn ($r) => [
                'id'         => $r->id,
                'date'       => $r->report_date->format('D, M j'),
                'total_hours'=> $r->total_hours,
                'task_count' => $r->reportTasks->count(),
                'summary'    => $r->summary,
                'show_url'   => route('daily-reports.show', $r),
            ]);

        return Inertia::render('Reports/EmployeeProgress', [
            'employee'    => [
                'id'        => $user->id,
                'name'      => $user->name,
                'avatar_url'=> $user->avatar_url,
                'job_title' => $user->job_title ?? $user->department,
                'email'     => $user->email,
            ],
            'from'        => $from->format('Y-m-d'),
            'to'          => $to->format('Y-m-d'),
            'summary'     => [
                'total_hours'   => $totalHours,
                'task_count'    => $byTask->count(),
                'avg_per_day'   => $days > 0 ? round($totalHours / $days, 1) : 0,
                'reports_count' => $dailyReports->count(),
                'manual_hours'  => $manualHours,
            ],
            'hours_by_day'  => $hoursByDay,
            'tasks'         => $byTask,
            'daily_reports' => $dailyReports,
            'users'         => User::where('is_active', true)->orderBy('name')
                ->get()->map(fn ($u) => [
                    'id'   => $u->id,
                    'name' => $u->name,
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

        // All tasks for this project (non-archived, non-deleted)
        $tasks = Task::with(['assignees', 'timeEntries' => fn ($q) => $q->whereNotNull('stopped_at')
                ->whereBetween('started_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ])
            ->where('project_id', $project->id)
            ->whereNull('parent_id')
            ->get();

        // Hours per task
        $taskRows = $tasks->map(function ($task) {
            $taskHours = round($task->timeEntries->sum('duration_seconds') / 3600, 2);

            // Hours per assignee for this task
            $byMember = $task->timeEntries
                ->groupBy('user_id')
                ->map(fn ($entries) => round($entries->sum('duration_seconds') / 3600, 2));

            return [
                'id'              => $task->id,
                'title'           => $task->title,
                'ticket_number'   => $task->ticket_number,
                'status'          => $task->status,
                'priority'        => $task->priority,
                'estimated_hours' => $task->estimated_hours ? round($task->estimated_hours, 1) : null,
                'hours_logged'    => $taskHours,
                'burn_pct'        => $task->estimated_hours > 0 ? min(200, round($taskHours / $task->estimated_hours * 100)) : null,
                'assignees'       => $task->assignees->map(fn ($u) => [
                    'id'         => $u->id,
                    'name'       => $u->name,
                    'avatar_url' => $u->avatar_url,
                    'hours'      => $byMember[$u->id] ?? 0,
                ])->values(),
                'show_url'        => route('projects.tasks.show', $task),
            ];
        })->sortByDesc('hours_logged')->values();

        // All time entries for the project in range
        $allEntries = TimeEntry::with('user')
            ->where('project_id', $project->id)
            ->whereNotNull('stopped_at')
            ->whereBetween('started_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->get();

        $totalHours     = round($allEntries->sum('duration_seconds') / 3600, 1);
        $estimatedTotal = round($tasks->whereNotNull('estimated_hours')->sum('estimated_hours'), 1);
        $burnRate       = $estimatedTotal > 0 ? min(200, round($totalHours / $estimatedTotal * 100)) : null;

        // Hours by day
        $hoursByDay = $allEntries
            ->groupBy(fn ($e) => $e->started_at->format('Y-m-d'))
            ->map(fn ($day) => round($day->sum('duration_seconds') / 3600, 2))
            ->sortKeys();

        // Hours by member
        $byMember = $allEntries
            ->groupBy('user_id')
            ->map(fn ($entries) => [
                'name'       => $entries->first()->user?->name ?? 'Unknown',
                'avatar_url' => $entries->first()->user?->avatar_url ?? '',
                'hours'      => round($entries->sum('duration_seconds') / 3600, 2),
            ])
            ->sortByDesc('hours')
            ->values();

        $statusCounts = [
            'todo'        => $tasks->where('status', 'todo')->count(),
            'in_progress' => $tasks->whereIn('status', ['in_progress', 'in_review', 'qa_testing'])->count(),
            'done'        => $tasks->where('status', 'done')->count(),
        ];

        return Inertia::render('Reports/ProjectProgress', [
            'project'    => [
                'id'          => $project->id,
                'name'        => $project->name,
                'color'       => $project->color ?? '#6366f1',
                'status'      => $project->status,
                'start_date'  => $project->start_date?->format('M j, Y'),
                'due_date'    => $project->due_date?->format('M j, Y'),
                'budget'      => $project->budget,
                'show_url'    => route('projects.show', $project),
            ],
            'from'       => $from->format('Y-m-d'),
            'to'         => $to->format('Y-m-d'),
            'summary'    => [
                'total_hours'      => $totalHours,
                'estimated_hours'  => $estimatedTotal,
                'burn_rate'        => $burnRate,
                'tasks_total'      => $tasks->count(),
                'tasks_done'       => $statusCounts['done'],
                'tasks_in_progress'=> $statusCounts['in_progress'],
                'tasks_todo'       => $statusCounts['todo'],
                'completion_pct'   => $tasks->count() > 0 ? round($statusCounts['done'] / $tasks->count() * 100) : 0,
            ],
            'tasks'        => $taskRows,
            'hours_by_day' => $hoursByDay,
            'by_member'    => $byMember,
            'projects'     => Project::orderBy('name')->get()->map(fn ($p) => [
                'id'   => $p->id,
                'name' => $p->name,
                'show_url' => route('reports.project-progress', $p),
            ])->values(),
        ]);
    }

    // -------------------------------------------------------------------------
    // Employee Progress — exports
    // -------------------------------------------------------------------------

    public function employeeProgressExportPdf(Request $request, User $user)
    {
        $from = Carbon::parse($request->input('from', now()->startOfMonth()->format('Y-m-d')));
        $to   = Carbon::parse($request->input('to',   now()->format('Y-m-d')));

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

        $tasks = $entries
            ->filter(fn ($e) => $e->task_id)
            ->groupBy('task_id')
            ->map(function ($taskEntries) {
                $task = $taskEntries->first()->task;
                return [
                    'task_id'         => $task->id,
                    'title'           => $task->title,
                    'ticket_number'   => $task->ticket_number,
                    'project_name'    => $task->project?->name ?? '—',
                    'status'          => $task->status,
                    'estimated_hours' => $task->estimated_hours ? round($task->estimated_hours, 1) : null,
                    'hours_logged'    => round($taskEntries->sum('duration_seconds') / 3600, 2),
                ];
            })
            ->sortByDesc('hours_logged')
            ->values();

        $dailyReports = DailyReport::with('reportTasks')
            ->where('user_id', $user->id)
            ->whereBetween('report_date', [$from, $to])
            ->orderByDesc('report_date')
            ->get()
            ->map(fn ($r) => [
                'date'        => $r->report_date->format('D, M j'),
                'total_hours' => $r->total_hours,
                'task_count'  => $r->reportTasks->count(),
                'summary'     => $r->summary,
            ]);

        $summary = [
            'total_hours'   => $totalHours,
            'task_count'    => $tasks->count(),
            'avg_per_day'   => $days > 0 ? round($totalHours / $days, 1) : 0,
            'reports_count' => $dailyReports->count(),
        ];

        $data = compact('user', 'from', 'to', 'summary', 'hoursByDay', 'tasks', 'dailyReports');
        $data['employee'] = $user;

        $path = $this->reportService->exportToPdf('reports.pdf.employee-progress', $data, 'portrait');
        $filename = 'employee-progress-' . str($user->name)->slug() . '-' . $from->format('Y-m-d') . '.pdf';
        return response()->download($path, $filename)->deleteFileAfterSend();
    }

    public function employeeProgressExportCsv(Request $request, User $user)
    {
        $from = Carbon::parse($request->input('from', now()->startOfMonth()->format('Y-m-d')));
        $to   = Carbon::parse($request->input('to',   now()->format('Y-m-d')));

        $entries = TimeEntry::with(['task.project'])
            ->where('user_id', $user->id)
            ->whereNotNull('stopped_at')
            ->whereBetween('started_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->orderBy('started_at')
            ->get();

        $filename = 'employee-progress-' . str($user->name)->slug() . '-' . $from->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($entries, $user, $from, $to) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Employee Progress Report — ' . $user->name]);
            fputcsv($handle, ['Period: ' . $from->format('M j, Y') . ' to ' . $to->format('M j, Y')]);
            fputcsv($handle, []);

            // Summary
            $totalHours = round($entries->sum('duration_seconds') / 3600, 1);
            fputcsv($handle, ['Summary']);
            fputcsv($handle, ['Total Hours', 'Tasks Worked', 'Avg per Day', 'Daily Reports']);
            $days = $from->diffInDays($to) + 1;
            $taskCount = $entries->filter(fn ($e) => $e->task_id)->groupBy('task_id')->count();
            $reportsCount = DailyReport::where('user_id', $user->id)->whereBetween('report_date', [$from, $to])->count();
            fputcsv($handle, [
                $totalHours . 'h',
                $taskCount,
                ($days > 0 ? round($totalHours / $days, 1) : 0) . 'h',
                $reportsCount,
            ]);
            fputcsv($handle, []);

            // Hours by day
            fputcsv($handle, ['Hours by Day']);
            fputcsv($handle, ['Date', 'Hours']);
            $byDay = $entries->groupBy(fn ($e) => $e->started_at->format('Y-m-d'))->sortKeys();
            foreach ($byDay as $date => $dayEntries) {
                fputcsv($handle, [$date, round($dayEntries->sum('duration_seconds') / 3600, 2)]);
            }
            fputcsv($handle, []);

            // Tasks
            fputcsv($handle, ['Tasks Worked On']);
            fputcsv($handle, ['Ticket', 'Task', 'Project', 'Status', 'Estimated Hours', 'Hours Logged']);
            $byTask = $entries->filter(fn ($e) => $e->task_id)->groupBy('task_id')->sortByDesc(fn ($g) => $g->sum('duration_seconds'));
            foreach ($byTask as $taskId => $taskEntries) {
                $task = $taskEntries->first()->task;
                fputcsv($handle, [
                    $task->ticket_number ?? '',
                    $task->title,
                    $task->project?->name ?? '—',
                    ucfirst(str_replace('_', ' ', $task->status)),
                    $task->estimated_hours ? round($task->estimated_hours, 1) : '',
                    round($taskEntries->sum('duration_seconds') / 3600, 2),
                ]);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    // -------------------------------------------------------------------------
    // Project Progress — exports
    // -------------------------------------------------------------------------

    public function projectProgressExportPdf(Request $request, Project $project)
    {
        $from = Carbon::parse($request->input('from', $project->start_date?->format('Y-m-d') ?? now()->startOfMonth()->format('Y-m-d')));
        $to   = Carbon::parse($request->input('to',   now()->format('Y-m-d')));

        $tasks = Task::with(['assignees', 'timeEntries' => fn ($q) => $q->whereNotNull('stopped_at')
                ->whereBetween('started_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])])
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
                'estimated_hours' => $task->estimated_hours ? round($task->estimated_hours, 1) : null,
                'hours_logged'    => $taskHours,
                'burn_pct'        => $task->estimated_hours > 0 ? min(200, round($taskHours / $task->estimated_hours * 100)) : null,
                'assignees'       => $task->assignees->map(fn ($u) => [
                    'name'  => $u->name,
                    'hours' => $byMember[$u->id] ?? 0,
                ])->values(),
            ];
        })->sortByDesc('hours_logged')->values();

        $allEntries     = TimeEntry::with('user')->where('project_id', $project->id)->whereNotNull('stopped_at')
            ->whereBetween('started_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])->get();
        $totalHours     = round($allEntries->sum('duration_seconds') / 3600, 1);
        $estimatedTotal = round($tasks->whereNotNull('estimated_hours')->sum('estimated_hours'), 1);
        $burnRate       = $estimatedTotal > 0 ? min(200, round($totalHours / $estimatedTotal * 100)) : null;

        $hoursByDay = $allEntries->groupBy(fn ($e) => $e->started_at->format('Y-m-d'))
            ->map(fn ($d) => round($d->sum('duration_seconds') / 3600, 2))->sortKeys();

        $byMember = $allEntries->groupBy('user_id')
            ->map(fn ($e) => ['name' => $e->first()->user?->name ?? 'Unknown', 'hours' => round($e->sum('duration_seconds') / 3600, 2)])
            ->sortByDesc('hours')->values();

        $statusCounts = [
            'todo'        => $tasks->where('status', 'todo')->count(),
            'in_progress' => $tasks->whereIn('status', ['in_progress', 'in_review', 'qa_testing'])->count(),
            'done'        => $tasks->where('status', 'done')->count(),
        ];

        $summary = [
            'total_hours'       => $totalHours,
            'estimated_hours'   => $estimatedTotal,
            'burn_rate'         => $burnRate,
            'tasks_total'       => $tasks->count(),
            'tasks_done'        => $statusCounts['done'],
            'tasks_in_progress' => $statusCounts['in_progress'],
            'tasks_todo'        => $statusCounts['todo'],
            'completion_pct'    => $tasks->count() > 0 ? round($statusCounts['done'] / $tasks->count() * 100) : 0,
        ];

        $data = compact('project', 'from', 'to', 'summary', 'taskRows', 'hoursByDay', 'byMember');
        $data['tasks'] = $taskRows;

        $path     = $this->reportService->exportToPdf('reports.pdf.project-progress', $data, 'portrait');
        $filename = 'project-progress-' . str($project->name)->slug() . '-' . $from->format('Y-m-d') . '.pdf';
        return response()->download($path, $filename)->deleteFileAfterSend();
    }

    public function projectProgressExportCsv(Request $request, Project $project)
    {
        $from = Carbon::parse($request->input('from', $project->start_date?->format('Y-m-d') ?? now()->startOfMonth()->format('Y-m-d')));
        $to   = Carbon::parse($request->input('to',   now()->format('Y-m-d')));

        $tasks      = Task::with(['assignees', 'timeEntries' => fn ($q) => $q->whereNotNull('stopped_at')
                ->whereBetween('started_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])])
            ->where('project_id', $project->id)->whereNull('parent_id')->get();
        $allEntries = TimeEntry::with('user')->where('project_id', $project->id)->whereNotNull('stopped_at')
            ->whereBetween('started_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])->get();

        $filename = 'project-progress-' . str($project->name)->slug() . '-' . $from->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($project, $from, $to, $tasks, $allEntries) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Project Progress Report — ' . $project->name]);
            fputcsv($handle, ['Period: ' . $from->format('M j, Y') . ' to ' . $to->format('M j, Y')]);
            fputcsv($handle, []);

            // Summary
            $totalHours     = round($allEntries->sum('duration_seconds') / 3600, 1);
            $estimatedTotal = round($tasks->whereNotNull('estimated_hours')->sum('estimated_hours'), 1);
            $burnRate       = $estimatedTotal > 0 ? min(200, round($totalHours / $estimatedTotal * 100)) . '%' : '—';
            $done           = $tasks->where('status', 'done')->count();
            $completionPct  = $tasks->count() > 0 ? round($done / $tasks->count() * 100) : 0;
            fputcsv($handle, ['Summary']);
            fputcsv($handle, ['Hours Logged', 'Estimated Hours', 'Burn Rate', 'Tasks Done', 'Task Completion']);
            fputcsv($handle, [$totalHours . 'h', $estimatedTotal ? $estimatedTotal . 'h' : '—', $burnRate, $done . '/' . $tasks->count(), $completionPct . '%']);
            fputcsv($handle, []);

            // Hours by day
            fputcsv($handle, ['Hours by Day']);
            fputcsv($handle, ['Date', 'Hours']);
            $byDay = $allEntries->groupBy(fn ($e) => $e->started_at->format('Y-m-d'))->sortKeys();
            foreach ($byDay as $date => $dayEntries) {
                fputcsv($handle, [$date, round($dayEntries->sum('duration_seconds') / 3600, 2)]);
            }
            fputcsv($handle, []);

            // By member
            fputcsv($handle, ['Hours by Member']);
            fputcsv($handle, ['Member', 'Hours']);
            $byMember = $allEntries->groupBy('user_id')->map(fn ($e) => [$e->first()->user?->name ?? 'Unknown', round($e->sum('duration_seconds') / 3600, 2)])->sortByDesc(fn ($r) => $r[1]);
            foreach ($byMember as $row) {
                fputcsv($handle, $row);
            }
            fputcsv($handle, []);

            // Tasks
            fputcsv($handle, ['Tasks']);
            fputcsv($handle, ['Ticket', 'Task', 'Status', 'Assignees', 'Estimated Hours', 'Hours Logged', 'Burn %']);
            foreach ($tasks->sortByDesc(fn ($t) => $t->timeEntries->sum('duration_seconds')) as $task) {
                $taskHours = round($task->timeEntries->sum('duration_seconds') / 3600, 2);
                $burn      = $task->estimated_hours > 0 ? min(200, round($taskHours / $task->estimated_hours * 100)) . '%' : '—';
                fputcsv($handle, [
                    $task->ticket_number ?? '',
                    $task->title,
                    ucfirst(str_replace('_', ' ', $task->status)),
                    $task->assignees->pluck('name')->join(', '),
                    $task->estimated_hours ? round($task->estimated_hours, 1) : '',
                    $taskHours,
                    $burn,
                ]);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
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
