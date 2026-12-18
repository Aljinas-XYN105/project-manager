<?php

namespace App\Http\Controllers;

use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Notifications\LeaveRequested;
use App\Notifications\LeaveReviewed;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class LeaveController extends Controller
{
    public function index(Request $request)
    {
        $user  = $request->user();
        $year  = (int) $request->input('year', now()->year);
        $types = LeaveType::active()->orderBy('name')->get();
        $usage = $user->leaveUsage($year);

        $balances = $types->map(fn (LeaveType $t) => (object) [
            'type'      => $t,
            'approved'  => $usage[$t->id]['approved'] ?? 0,
            'pending'   => $usage[$t->id]['pending'] ?? 0,
            'remaining' => $t->is_unlimited ? null : max(0, $t->days_per_year - ($usage[$t->id]['approved'] ?? 0) - ($usage[$t->id]['pending'] ?? 0)),
        ]);

        $requests = $user->leaveRequests()->with(['type', 'reviewer'])->latest('start_date')->paginate(15);

        return Inertia::render('Leave/Index', [
            'year'      => $year,
            'balances'  => $balances->map(fn ($b) => [
                'type' => [
                    'id'           => $b->type->id,
                    'name'         => $b->type->name,
                    'color'        => $b->type->color,
                    'is_unlimited' => $b->type->is_unlimited,
                    'days_per_year'=> $b->type->days_per_year,
                    'is_paid'      => $b->type->is_paid,
                ],
                'approved'  => $b->approved,
                'pending'   => $b->pending,
                'remaining' => $b->remaining,
                'label'     => $b->type->name.' — '.($b->remaining === null ? 'unlimited' : rtrim(rtrim(number_format($b->remaining, 1), '0'), '.').' left'),
            ]),
            'types'    => $types->map(fn ($t) => ['id' => $t->id, 'name' => $t->name]),
            'requests' => $requests->through(fn ($r) => [
                'id'          => $r->id,
                'type'        => ['name' => $r->type->name, 'color' => $r->type->color],
                'days'        => $r->days,
                'date_range'  => $r->date_range,
                'reason'      => $r->reason,
                'status'      => $r->status,
                'reviewer'    => $r->reviewer ? ['name' => $r->reviewer->name] : null,
                'reviewed_at' => $r->reviewed_at?->diffForHumans(),
                'review_note' => $r->review_note,
                'can_cancel'  => $r->status === 'pending' || ($r->status === 'approved' && ($r->start_date->isFuture() || $r->start_date->isToday())),
                'cancel_url'  => route('leave.cancel', $r),
                'edit_url'    => $r->status === 'pending' ? route('leave.edit', $r) : null,
            ]),
            'holidays'      => Holiday::upcoming()->limit(6)->get()->map(fn ($h) => [
                'name'       => $h->name,
                'month'      => $h->date->format('M'),
                'day'        => $h->date->format('j'),
                'weekday'    => $h->date->format('l'),
                'ago'        => $h->date->diffForHumans(),
            ]),
            'pending_review' => $this->reviewableQuery($user)->where('status', 'pending')->count(),
            'manager_name'   => $user->manager?->name,
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'leave_type_id' => ['required', 'exists:leave_types,id'],
            'start_date'    => ['required', 'date'],
            'end_date'      => ['required', 'date', 'after_or_equal:start_date'],
            'is_half_day'   => ['nullable', 'boolean'],
            'reason'        => ['nullable', 'string', 'max:1000'],
        ]);

        $type  = LeaveType::active()->findOrFail($data['leave_type_id']);
        $start = Carbon::parse($data['start_date'])->startOfDay();
        $end   = Carbon::parse($data['end_date'])->startOfDay();
        $half  = $request->boolean('is_half_day') && $start->equalTo($end);
        $days  = LeaveRequest::countWorkingDays($start, $end, $half);

        if ($days <= 0) {
            throw ValidationException::withMessages(['start_date' => 'The selected dates are all weekends or company holidays.']);
        }
        if ($start->diffInDays($end) > 90) {
            throw ValidationException::withMessages(['end_date' => 'A single request can cover at most 90 days.']);
        }

        $clash = $user->leaveRequests()->active()->overlapping($start->toDateString(), $end->toDateString())->with('type')->first();
        if ($clash) {
            throw ValidationException::withMessages(['start_date' => "This overlaps your {$clash->status} {$clash->type->name} ({$clash->date_range})."]);
        }

        if (! $type->is_unlimited) {
            $used = collect($user->leaveUsage($start->year)->get($type->id, ['approved' => 0, 'pending' => 0]))->sum();
            $left = $type->days_per_year - $used;
            if ($days > $left) {
                throw ValidationException::withMessages(['leave_type_id' => "Only {$left} day(s) of {$type->name} left in {$start->year} (requested {$days})."]);
            }
        }

        $leave = $user->leaveRequests()->create([
            'leave_type_id' => $type->id,
            'start_date'    => $start,
            'end_date'      => $end,
            'is_half_day'   => $half,
            'days'          => $days,
            'reason'        => $data['reason'] ?? null,
            'status'        => 'pending',
        ])->load(['user', 'type']);

        try {
            Notification::send($this->approversFor($user), new LeaveRequested($leave));
        } catch (\Throwable $e) {
            \Log::warning('Leave request notification failed', ['leave_id' => $leave->id, 'error' => $e->getMessage()]);
        }

        return redirect()->route('leave.index')->with('success', "Leave request for {$days} day(s) sent for approval.");
    }

    public function editLeave(Request $request, LeaveRequest $leave)
    {
        abort_unless($leave->user_id === $request->user()->id, 403);
        abort_unless($leave->status === 'pending', 422);

        $types = LeaveType::active()->orderBy('name')->get();

        return Inertia::render('Leave/Edit', [
            'leave' => [
                'id'            => $leave->id,
                'leave_type_id' => $leave->leave_type_id,
                'start_date'    => $leave->start_date->format('Y-m-d'),
                'end_date'      => $leave->end_date->format('Y-m-d'),
                'is_half_day'   => $leave->is_half_day,
                'reason'        => $leave->reason,
                'update_url'    => route('leave.update', $leave),
                'index_url'     => route('leave.index'),
            ],
            'types' => $types->map(fn ($t) => ['id' => $t->id, 'name' => $t->name]),
        ]);
    }

    public function updateLeave(Request $request, LeaveRequest $leave)
    {
        abort_unless($leave->user_id === $request->user()->id, 403);
        abort_unless($leave->status === 'pending', 422);

        $user = $request->user();
        $data = $request->validate([
            'leave_type_id' => ['required', 'exists:leave_types,id'],
            'start_date'    => ['required', 'date'],
            'end_date'      => ['required', 'date', 'after_or_equal:start_date'],
            'is_half_day'   => ['nullable', 'boolean'],
            'reason'        => ['nullable', 'string', 'max:1000'],
        ]);

        $type  = LeaveType::active()->findOrFail($data['leave_type_id']);
        $start = Carbon::parse($data['start_date'])->startOfDay();
        $end   = Carbon::parse($data['end_date'])->startOfDay();
        $half  = $request->boolean('is_half_day') && $start->equalTo($end);
        $days  = LeaveRequest::countWorkingDays($start, $end, $half);

        if ($days <= 0) {
            throw ValidationException::withMessages(['start_date' => 'The selected dates are all weekends or company holidays.']);
        }

        if ($start->diffInDays($end) > 90) {
            throw ValidationException::withMessages(['end_date' => 'A single request can cover at most 90 days.']);
        }

        $clash = $user->leaveRequests()->active()->where('id', '!=', $leave->id)
            ->overlapping($start->toDateString(), $end->toDateString())->with('type')->first();
        if ($clash) {
            throw ValidationException::withMessages(['start_date' => "This overlaps your {$clash->status} {$clash->type->name} ({$clash->date_range})."]);
        }

        if (! $type->is_unlimited) {
            $used = collect($user->leaveUsage($start->year))->get($type->id, ['approved' => 0, 'pending' => 0]);
            // This request's own days only count against the balance it is already in.
            $ownDays = $leave->leave_type_id === $type->id && $leave->start_date->year === $start->year ? $leave->days : 0;
            $usedDays = ($used['approved'] ?? 0) + ($used['pending'] ?? 0) - $ownDays;
            $left = $type->days_per_year - $usedDays;
            if ($days > $left) {
                throw ValidationException::withMessages(['leave_type_id' => "Only {$left} day(s) of {$type->name} left in {$start->year} (requested {$days})."]);
            }
        }

        $leave->update([
            'leave_type_id' => $type->id,
            'start_date'    => $start,
            'end_date'      => $end,
            'is_half_day'   => $half,
            'days'          => $days,
            'reason'        => $data['reason'] ?? null,
        ]);

        return redirect()->route('leave.index')->with('success', "Leave request updated for {$days} day(s).");
    }

    public function cancel(Request $request, LeaveRequest $leave)
    {
        abort_unless($leave->user_id === $request->user()->id, 403);

        if (! in_array($leave->status, ['pending', 'approved']) || ($leave->status === 'approved' && $leave->start_date->isPast() && ! $leave->start_date->isToday())) {
            return back()->with('error', 'Only pending requests, or approved leave that has not started, can be cancelled.');
        }

        $leave->update(['status' => 'cancelled']);

        return back()->with('success', 'Leave request cancelled.');
    }

    public function approvals(Request $request)
    {
        $user = $request->user();
        $status = $request->input('status', 'pending');

        $requests = $this->reviewableQuery($user)
            ->with(['user', 'type', 'reviewer'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderBy($status === 'pending' ? 'start_date' : 'updated_at', $status === 'pending' ? 'asc' : 'desc')
            ->paginate(20)
            ->withQueryString();

        // Who else from the same people is off during each pending request, to spot coverage gaps.
        $overlaps = [];
        foreach ($requests as $r) {
            if ($r->status === 'pending') {
                $overlaps[$r->id] = LeaveRequest::with('user:id,name')
                    ->where('status', 'approved')->where('user_id', '!=', $r->user_id)
                    ->overlapping($r->start_date->toDateString(), $r->end_date->toDateString())
                    ->get()->pluck('user.name')->unique()->values();
            }
        }

        $statuses = \App\Models\LeaveRequest::STATUSES;
        $authUser = $user;

        return Inertia::render('Leave/Approvals', [
            'requests' => $requests->through(fn ($r) => [
                'id'          => $r->id,
                'user'        => [
                    'name'       => $r->user->name,
                    'avatar_url' => $r->user->avatar_url,
                    'department' => $r->user->department,
                    'job_title'  => $r->user->job_title,
                    'show_url'   => route('users.show', $r->user),
                ],
                'type'        => ['name' => $r->type->name, 'color' => $r->type->color],
                'days'        => rtrim(rtrim(number_format((float)$r->days, 1), '0'), '.'),
                'date_range'  => $r->date_range,
                'reason'      => $r->reason,
                'status'      => $r->status,
                'status_label'=> $statuses[$r->status]['label'] ?? $r->status,
                'status_class'=> $statuses[$r->status]['class'] ?? '',
                'can_review'  => $r->status === 'pending' && $r->canBeReviewedBy($authUser),
                'reviewer'    => $r->reviewer ? ['name' => $r->reviewer->name] : null,
                'reviewed_at' => $r->reviewed_at?->diffForHumans(),
                'review_note' => $r->review_note,
                'created_at'  => $r->created_at->diffForHumans(),
                'review_url'  => route('leave.review', $r),
                'overlaps'    => array_values(($overlaps[$r->id] ?? collect())->all()),
            ]),
            'status'          => $status,
            'is_global_view'  => $user->hasRole('admin') || $user->can('leave.approve'),
            'calendar_url'    => route('leave.calendar'),
        ]);
    }

    public function review(Request $request, LeaveRequest $leave)
    {
        abort_unless($leave->canBeReviewedBy($request->user()), 403);

        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'note'     => ['nullable', 'string', 'max:500', 'required_if:decision,rejected'],
        ], ['note.required_if' => 'Please give a reason when declining.']);

        if ($leave->status !== 'pending') {
            return back()->with('error', 'This request was already '.$leave->status.'.');
        }

        $leave->update([
            'status'      => $data['decision'],
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_note' => $data['note'] ?? null,
        ]);

        try {
            $leave->user->notify(new LeaveReviewed($leave->load(['type', 'reviewer'])));
        } catch (\Throwable $e) {
            \Log::warning('Leave review notification failed', ['leave_id' => $leave->id, 'error' => $e->getMessage()]);
        }

        return back()->with('success', "{$leave->user->name}'s leave ".($data['decision'] === 'approved' ? 'approved' : 'declined').'.');
    }

    public function calendar(Request $request)
    {
        $month = $request->filled('month') ? Carbon::parse($request->input('month').'-01') : now()->startOfMonth();
        $start = $month->copy()->startOfMonth()->startOfWeek(Carbon::SUNDAY);
        $end   = $month->copy()->endOfMonth()->endOfWeek(Carbon::SATURDAY);

        $leaves = LeaveRequest::with(['user:id,name,avatar,department', 'type'])
            ->whereIn('status', ['approved', 'pending'])
            ->overlapping($start->toDateString(), $end->toDateString())
            ->when($request->filled('department'), fn ($q) => $q->whereHas('user', fn ($u) => $u->where('department', $request->input('department'))))
            ->get();

        $holidays = Holiday::whereDate('date', '>=', $start->toDateString())->whereDate('date', '<=', $end->toDateString())->get()
            ->keyBy(fn ($h) => $h->date->toDateString());

        $departments = User::active()->whereNotNull('department')->select('department')->distinct()->orderBy('department')->pluck('department');

        $calDays = [];
        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $date = $day->toDateString();
            $inMonth = $day->month === $month->month;
            $holiday = $holidays->get($date);
            $off = $leaves->filter(fn ($l) => $l->start_date->toDateString() <= $date && $l->end_date->toDateString() >= $date);
            $calDays[] = [
                'date'       => $date,
                'day'        => $day->day,
                'is_today'   => $day->isToday(),
                'in_month'   => $inMonth,
                'is_weekend' => $day->isWeekend(),
                'holiday'    => $holiday ? ['name' => $holiday->name] : null,
                'leaves'     => $off->map(fn ($l) => [
                    'name'       => $l->user->name,
                    'type_name'  => $l->type->name,
                    'type_color' => $l->type->color,
                    'status'     => $l->status,
                    'is_half_day'=> $l->is_half_day,
                ])->values()->all(),
                'total_count' => $off->count(),
            ];
        }

        $leaveTypes = $leaves->pluck('type')->unique('id')->map(fn ($t) => ['name' => $t->name, 'color' => $t->color])->values();

        $qs = $request->only('department');
        return Inertia::render('Leave/Calendar', [
            'month_label'  => $month->format('F Y'),
            'month_param'  => $month->format('Y-m'),
            'cal_days'     => $calDays,
            'leave_types'  => $leaveTypes,
            'departments'  => $departments,
            'filters'      => ['department' => $request->input('department', '')],
            'prev_url'     => route('leave.calendar', array_merge(['month' => $month->copy()->subMonth()->format('Y-m')], $qs)),
            'next_url'     => route('leave.calendar', array_merge(['month' => $month->copy()->addMonth()->format('Y-m')], $qs)),
            'this_month_url' => route('leave.calendar', $qs),
            'leave_index_url' => route('leave.index'),
        ]);
    }

    /** Requests this user may decide on: everyone's for admins/approvers, otherwise their direct reports'. */
    private function reviewableQuery(User $user)
    {
        $query = LeaveRequest::query()->where('user_id', '!=', $user->id);

        if ($user->hasRole('admin') || $user->can('leave.approve')) {
            return $query;
        }

        return $query->whereIn('user_id', $user->directReports()->pluck('id'));
    }

    private function approversFor(User $employee)
    {
        // Notify all admins, managers, and HR managers.
        $approvers = User::active()->where('id', '!=', $employee->id)->get()
            ->filter(fn (User $u) => $u->hasRole(['admin', 'manager', 'hr_manager']) || $u->can('leave.approve'));

        // Also include the direct manager if they are not already in the list.
        if ($employee->manager && $employee->manager->is_active && $approvers->doesntContain('id', $employee->manager->id)) {
            $approvers = $approvers->push($employee->manager);
        }

        return $approvers;
    }
}
