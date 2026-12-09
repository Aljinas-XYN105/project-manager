<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Project Progress — {{ $project->name }}</title>
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1e293b; background: #fff; padding: 28px; }

  /* Header */
  .header { display: flex; align-items: flex-start; margin-bottom: 20px; padding-bottom: 16px; border-bottom: 2px solid #e2e8f0; }
  .dot { width: 16px; height: 16px; border-radius: 50%; flex-shrink: 0; margin-right: 12px; margin-top: 4px; }
  .header-info h1 { font-size: 20px; font-weight: 700; color: #1e293b; }
  .header-info .sub { color: #64748b; font-size: 11px; margin-top: 2px; }
  .header-meta { margin-left: auto; text-align: right; }
  .header-meta .label { font-size: 10px; color: #94a3b8; }
  .header-meta .value { font-size: 11px; color: #475569; font-weight: 600; }

  /* Stats */
  .stats { display: flex; gap: 10px; margin-bottom: 20px; }
  .stat-box { flex: 1; border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 14px; background: #f8fafc; }
  .stat-label { font-size: 10px; color: #64748b; margin-bottom: 2px; }
  .stat-value { font-size: 22px; font-weight: 700; color: #1e293b; line-height: 1; }
  .stat-value.green  { color: #059669; }
  .stat-value.amber  { color: #d97706; }
  .stat-value.red    { color: #e11d48; }
  .stat-value.purple { color: #7c3aed; }
  .stat-value.blue   { color: #2563eb; }

  /* Section heading */
  h2 { font-size: 13px; font-weight: 700; color: #1e293b; margin: 20px 0 8px; border-left: 3px solid {{ $project->color ?? '#6366f1' }}; padding-left: 8px; }

  /* Bar chart (horizontal) */
  .bar-table { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
  .bar-table td { padding: 2px 4px; vertical-align: middle; }
  .bar-label { font-size: 9px; color: #64748b; white-space: nowrap; width: 60px; }
  .bar-wrap  { width: 100%; }
  .bar-fill  { height: 10px; border-radius: 3px; min-width: 2px; }
  .bar-hours { font-size: 9px; color: #475569; white-space: nowrap; width: 40px; text-align: right; }

  /* Two-column layout for charts */
  .two-col { display: flex; gap: 20px; margin-bottom: 4px; }
  .col-left  { flex: 2; }
  .col-right { flex: 1; }

  /* Overall progress */
  .progress-row { display: flex; align-items: center; gap: 8px; margin-bottom: 12px; }
  .progress-bar  { flex: 1; height: 10px; background: #e2e8f0; border-radius: 5px; }
  .progress-fill { height: 10px; border-radius: 5px; }
  .progress-pct  { font-size: 11px; font-weight: 700; color: #1e293b; white-space: nowrap; }
  .status-row { display: flex; gap: 16px; }
  .status-item { font-size: 10px; color: #64748b; }
  .status-item b { color: #1e293b; }

  /* Tables */
  table.data { width: 100%; border-collapse: collapse; margin-top: 4px; }
  thead tr { background: #f1f5f9; }
  th { text-align: left; padding: 7px 10px; font-size: 10px; font-weight: 600; color: #475569; border-bottom: 2px solid #e2e8f0; }
  td { padding: 6px 10px; border-bottom: 1px solid #f1f5f9; vertical-align: top; font-size: 10.5px; }
  tr:nth-child(even) td { background: #f8fafc; }
  .text-right  { text-align: right; }
  .text-center { text-align: center; }
  .mono { font-family: monospace; }
  .sub-row td { background: #f8fafc; padding-left: 24px; color: #475569; font-size: 10px; }

  /* Badges */
  .badge { display: inline-block; padding: 2px 7px; border-radius: 999px; font-size: 9.5px; font-weight: 600; }
  .badge-todo        { background: #f1f5f9; color: #475569; }
  .badge-in_progress { background: #dbeafe; color: #1d4ed8; }
  .badge-in_review   { background: #fef3c7; color: #92400e; }
  .badge-qa_testing  { background: #ede9fe; color: #5b21b6; }
  .badge-done        { background: #d1fae5; color: #065f46; }

  /* Footer */
  .footer { margin-top: 24px; color: #94a3b8; font-size: 9px; text-align: right; border-top: 1px solid #f1f5f9; padding-top: 8px; }
</style>
</head>
<body>

<!-- Header -->
<div class="header">
  <div class="dot" style="background:{{ $project->color ?? '#6366f1' }}"></div>
  <div class="header-info">
    <h1>{{ $project->name }}</h1>
    <div class="sub">
      {{ ucfirst(str_replace('_',' ',$project->status)) }}
      @if($project->due_date) · Due {{ \Carbon\Carbon::parse($project->due_date)->format('M j, Y') }} @endif
    </div>
  </div>
  <div class="header-meta">
    <div class="label">Period</div>
    <div class="value">{{ $from->format('M j, Y') }} — {{ $to->format('M j, Y') }}</div>
    <div class="label" style="margin-top:4px">Generated</div>
    <div class="value">{{ now()->format('M j, Y H:i') }}</div>
  </div>
</div>

<!-- Stats -->
@php
  $burnClass = $summary['burn_rate'] === null ? '' : ($summary['burn_rate'] > 100 ? 'red' : ($summary['burn_rate'] > 80 ? 'amber' : 'green'));
  $completionClass = $summary['completion_pct'] >= 100 ? 'green' : ($summary['completion_pct'] >= 50 ? 'blue' : 'purple');
@endphp
<div class="stats">
  <div class="stat-box">
    <div class="stat-label">Hours Logged</div>
    <div class="stat-value">{{ $summary['total_hours'] }}h</div>
    @if($summary['estimated_hours']) <div style="font-size:9px;color:#94a3b8;margin-top:2px">of {{ $summary['estimated_hours'] }}h est.</div> @endif
  </div>
  <div class="stat-box">
    <div class="stat-label">Burn Rate</div>
    <div class="stat-value {{ $burnClass }}">{{ $summary['burn_rate'] !== null ? $summary['burn_rate'].'%' : '—' }}</div>
    @if(!$summary['estimated_hours']) <div style="font-size:9px;color:#94a3b8;margin-top:2px">No estimates set</div> @endif
  </div>
  <div class="stat-box">
    <div class="stat-label">Task Completion</div>
    <div class="stat-value {{ $completionClass }}">{{ $summary['completion_pct'] }}%</div>
    <div style="font-size:9px;color:#94a3b8;margin-top:2px">{{ $summary['tasks_done'] }}/{{ $summary['tasks_total'] }} done</div>
  </div>
  <div class="stat-box">
    <div class="stat-label">In Progress</div>
    <div class="stat-value blue">{{ $summary['tasks_in_progress'] }}</div>
    <div style="font-size:9px;color:#94a3b8;margin-top:2px">{{ $summary['tasks_todo'] }} to do</div>
  </div>
</div>

<!-- Overall Progress Bar -->
@if($summary['tasks_total'])
<div style="margin-bottom:20px">
  @php $donePct = $summary['completion_pct']; @endphp
  <div class="progress-row">
    <div class="progress-bar">
      <div class="progress-fill" style="width:{{ $donePct }}%;background:{{ $project->color ?? '#6366f1' }}"></div>
    </div>
    <div class="progress-pct">{{ $donePct }}%</div>
  </div>
  <div class="status-row">
    <div class="status-item"><b>{{ $summary['tasks_done'] }}</b> Done</div>
    <div class="status-item"><b>{{ $summary['tasks_in_progress'] }}</b> In Progress</div>
    <div class="status-item"><b>{{ $summary['tasks_todo'] }}</b> To Do</div>
  </div>
</div>
@endif

<!-- Hours by Day + By Member side-by-side -->
<div class="two-col">
  @if(count($hoursByDay))
  <div class="col-left">
    <h2>Hours by Day</h2>
    @php $maxH = $hoursByDay->max() ?: 1; @endphp
    <table class="bar-table">
    @foreach($hoursByDay as $date => $hours)
      @php $pct = round($hours / $maxH * 100); @endphp
      <tr>
        <td class="bar-label">{{ \Carbon\Carbon::parse($date)->format('M j') }}</td>
        <td class="bar-wrap"><div class="bar-fill" style="width:{{ max(1, $pct) }}%;background:{{ $project->color ?? '#6366f1' }}"></div></td>
        <td class="bar-hours">{{ $hours }}h</td>
      </tr>
    @endforeach
    </table>
  </div>
  @endif

  @if(count($byMember))
  <div class="col-right">
    <h2>By Member</h2>
    @php $maxM = $byMember->max('hours') ?: 1; @endphp
    <table class="bar-table">
    @foreach($byMember as $m)
      @php $pct = round($m['hours'] / $maxM * 100); @endphp
      <tr>
        <td class="bar-label">{{ Str::words($m['name'], 1, '') }}</td>
        <td class="bar-wrap"><div class="bar-fill" style="width:{{ max(1, $pct) }}%;background:#8b5cf6"></div></td>
        <td class="bar-hours">{{ $m['hours'] }}h</td>
      </tr>
    @endforeach
    </table>
  </div>
  @endif
</div>

<!-- Tasks -->
@if(count($tasks))
<h2>Tasks</h2>
<table class="data">
  <thead>
    <tr>
      <th>Task</th>
      <th>Status</th>
      <th class="text-right">Est.</th>
      <th class="text-right">Logged</th>
      <th class="text-right">Burn</th>
    </tr>
  </thead>
  <tbody>
  @foreach($tasks as $task)
    <tr>
      <td>
        @if($task['ticket_number'])<span class="mono" style="color:#94a3b8;font-size:9px">{{ $task['ticket_number'] }} </span>@endif
        {{ $task['title'] }}
      </td>
      <td><span class="badge badge-{{ $task['status'] }}">{{ ucfirst(str_replace('_', ' ', $task['status'])) }}</span></td>
      <td class="text-right">{{ $task['estimated_hours'] ? $task['estimated_hours'].'h' : '—' }}</td>
      <td class="text-right" style="font-weight:600">{{ $task['hours_logged'] }}h</td>
      <td class="text-right">{{ $task['burn_pct'] !== null ? $task['burn_pct'].'%' : '—' }}</td>
    </tr>
    @foreach($task['assignees'] ?? [] as $assignee)
      @if($assignee['hours'] > 0)
      <tr class="sub-row">
        <td colspan="3" style="padding-left:20px">↳ {{ $assignee['name'] }}</td>
        <td class="text-right">{{ $assignee['hours'] }}h</td>
        <td></td>
      </tr>
      @endif
    @endforeach
  @endforeach
  </tbody>
</table>
@endif

<div class="footer">Workzen · Project Progress Report · {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
