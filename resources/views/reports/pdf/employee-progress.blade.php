<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Employee Progress — {{ $employee->name }}</title>
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1e293b; background: #fff; padding: 28px; }

  /* Header */
  .header { display: flex; align-items: flex-start; gap: 16px; margin-bottom: 20px; padding-bottom: 16px; border-bottom: 2px solid #e2e8f0; }
  .avatar { width: 48px; height: 48px; border-radius: 50%; background: #6366f1; color: #fff; font-size: 20px; font-weight: 700;
            display: flex; align-items: center; justify-content: center; flex-shrink: 0; overflow: hidden; }
  .avatar img { width: 48px; height: 48px; object-fit: cover; }
  .header-info h1 { font-size: 20px; font-weight: 700; color: #1e293b; }
  .header-info .role { color: #64748b; font-size: 11px; margin-top: 2px; }
  .header-meta { margin-left: auto; text-align: right; }
  .header-meta .label { font-size: 10px; color: #94a3b8; }
  .header-meta .value { font-size: 11px; color: #475569; font-weight: 600; }

  /* Stat boxes */
  .stats { display: flex; gap: 10px; margin-bottom: 20px; }
  .stat-box { flex: 1; border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 14px; background: #f8fafc; }
  .stat-label { font-size: 10px; color: #64748b; margin-bottom: 2px; }
  .stat-value { font-size: 22px; font-weight: 700; color: #1e293b; line-height: 1; }
  .stat-value.purple { color: #7c3aed; }
  .stat-value.blue   { color: #2563eb; }

  /* Section heading */
  h2 { font-size: 13px; font-weight: 700; color: #1e293b; margin: 20px 0 8px; border-left: 3px solid #6366f1; padding-left: 8px; }

  /* Bar chart (horizontal) */
  .bar-table { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
  .bar-table td { padding: 2px 4px; vertical-align: middle; }
  .bar-label { font-size: 9px; color: #64748b; white-space: nowrap; width: 60px; }
  .bar-wrap  { width: 100%; }
  .bar-fill  { height: 10px; background: #6366f1; border-radius: 3px; min-width: 2px; }
  .bar-hours { font-size: 9px; color: #475569; white-space: nowrap; width: 40px; text-align: right; }

  /* Tables */
  table.data { width: 100%; border-collapse: collapse; margin-top: 4px; }
  thead tr { background: #f1f5f9; }
  th { text-align: left; padding: 7px 10px; font-size: 10px; font-weight: 600; color: #475569; border-bottom: 2px solid #e2e8f0; }
  td { padding: 6px 10px; border-bottom: 1px solid #f1f5f9; vertical-align: top; font-size: 10.5px; }
  tr:nth-child(even) td { background: #f8fafc; }
  .text-right { text-align: right; }
  .text-center { text-align: center; }
  .mono { font-family: monospace; }

  /* Badges */
  .badge { display: inline-block; padding: 2px 7px; border-radius: 999px; font-size: 9.5px; font-weight: 600; }
  .badge-todo        { background: #f1f5f9; color: #475569; }
  .badge-in_progress { background: #dbeafe; color: #1d4ed8; }
  .badge-in_review   { background: #fef3c7; color: #92400e; }
  .badge-qa_testing  { background: #ede9fe; color: #5b21b6; }
  .badge-done        { background: #d1fae5; color: #065f46; }

  /* Progress bar inline */
  .progress-wrap { display: flex; align-items: center; gap: 6px; }
  .progress-bar  { flex: 1; height: 6px; background: #e2e8f0; border-radius: 3px; }
  .progress-fill { height: 6px; background: #6366f1; border-radius: 3px; }
  .progress-pct  { font-size: 9px; color: #64748b; white-space: nowrap; }

  /* Footer */
  .footer { margin-top: 24px; color: #94a3b8; font-size: 9px; text-align: right; border-top: 1px solid #f1f5f9; padding-top: 8px; }
</style>
</head>
<body>

<!-- Header -->
<div class="header">
  <div class="avatar">
    @if($employee->avatar_url)
      <img src="{{ $employee->avatar_url }}" alt="{{ $employee->name }}">
    @else
      {{ strtoupper(substr($employee->name, 0, 2)) }}
    @endif
  </div>
  <div class="header-info">
    <h1>{{ $employee->name }}</h1>
    <div class="role">{{ $employee->job_title ?? $employee->department ?? $employee->email }}</div>
  </div>
  <div class="header-meta">
    <div class="label">Period</div>
    <div class="value">{{ $from->format('M j, Y') }} — {{ $to->format('M j, Y') }}</div>
    <div class="label" style="margin-top:4px">Generated</div>
    <div class="value">{{ now()->format('M j, Y H:i') }}</div>
  </div>
</div>

<!-- Stats -->
<div class="stats">
  <div class="stat-box">
    <div class="stat-label">Hours Logged</div>
    <div class="stat-value">{{ $summary['total_hours'] }}h</div>
  </div>
  <div class="stat-box">
    <div class="stat-label">Tasks Worked</div>
    <div class="stat-value blue">{{ $summary['task_count'] }}</div>
  </div>
  <div class="stat-box">
    <div class="stat-label">Avg / Day</div>
    <div class="stat-value purple">{{ $summary['avg_per_day'] }}h</div>
  </div>
  <div class="stat-box">
    <div class="stat-label">Daily Reports</div>
    <div class="stat-value">{{ $summary['reports_count'] }}</div>
  </div>
</div>

<!-- Hours by Day -->
@if(count($hoursByDay))
<h2>Hours by Day</h2>
@php $maxH = $hoursByDay->max() ?: 1; @endphp
<table class="bar-table">
@foreach($hoursByDay as $date => $hours)
  @php $dateLabel = \Carbon\Carbon::parse($date)->format('M j'); $pct = round($hours / $maxH * 100); @endphp
  <tr>
    <td class="bar-label">{{ $dateLabel }}</td>
    <td class="bar-wrap"><div class="bar-fill" style="width:{{ max(1, $pct) }}%"></div></td>
    <td class="bar-hours">{{ $hours }}h</td>
  </tr>
@endforeach
</table>
@endif

<!-- Tasks Worked On -->
@if(count($tasks))
<h2>Tasks Worked On</h2>
<table class="data">
  <thead>
    <tr>
      <th>Task</th>
      <th>Project</th>
      <th>Status</th>
      <th class="text-right">Est.</th>
      <th class="text-right">Logged</th>
    </tr>
  </thead>
  <tbody>
  @foreach($tasks as $task)
    <tr>
      <td>
        @if($task['ticket_number'])<span class="mono" style="color:#94a3b8;font-size:9px">{{ $task['ticket_number'] }} </span>@endif
        {{ $task['title'] }}
      </td>
      <td style="color:#64748b">{{ $task['project_name'] }}</td>
      <td><span class="badge badge-{{ $task['status'] }}">{{ ucfirst(str_replace('_', ' ', $task['status'])) }}</span></td>
      <td class="text-right">{{ $task['estimated_hours'] ? $task['estimated_hours'].'h' : '—' }}</td>
      <td class="text-right" style="font-weight:600">{{ $task['hours_logged'] }}h</td>
    </tr>
  @endforeach
  </tbody>
</table>
@endif

<!-- Daily Reports -->
@if(count($dailyReports))
<h2>Daily Reports</h2>
<table class="data">
  <thead>
    <tr>
      <th>Date</th>
      <th>Summary</th>
      <th class="text-center">Tasks</th>
      <th class="text-right">Hours</th>
    </tr>
  </thead>
  <tbody>
  @foreach($dailyReports as $report)
    <tr>
      <td style="white-space:nowrap">{{ $report['date'] }}</td>
      <td style="color:#475569">{{ Str::limit($report['summary'] ?? '—', 80) }}</td>
      <td class="text-center">{{ $report['task_count'] }}</td>
      <td class="text-right" style="font-weight:600">{{ $report['total_hours'] }}h</td>
    </tr>
  @endforeach
  </tbody>
</table>
@endif

<div class="footer">Workzen · Employee Progress Report · {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
