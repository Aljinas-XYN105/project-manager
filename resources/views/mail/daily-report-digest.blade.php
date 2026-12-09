<x-mail::message>
# Daily Report Digest — {{ $dateLabel }}

Hi {{ $manager->name }},

Here is a summary of daily reports submitted by your team members for **{{ $dateLabel }}**.

---

@foreach ($reports as $report)
## {{ $report->user->name }}
*{{ $report->total_hours }} hour(s) logged*

@if ($report->reportTasks->isNotEmpty())
**Tasks worked on:**

@foreach ($report->reportTasks as $task)
- **{{ $task->task_description }}**
  {{ $task->hours_spent }}h spent@if ($task->status_update) · Status: {{ str_replace('_', ' ', ucfirst($task->status_update)) }}@endif@if ($task->is_blocked) ⚠️ **Blocked**@endif
@if ($task->notes)
  *{{ $task->notes }}*
@endif
@endforeach
@endif

@if ($report->summary)
**Summary:** {{ $report->summary }}

@endif
@if ($report->plan_for_tomorrow)
**Plan for tomorrow:** {{ $report->plan_for_tomorrow }}

@endif
@if ($report->blockers)
**Blockers:** {{ $report->blockers }}

@endif
<x-mail::button :url="route('daily-reports.show', $report)" color="primary">
View Full Report
</x-mail::button>

---

@endforeach

{{ config('app.name') }}
</x-mail::message>
