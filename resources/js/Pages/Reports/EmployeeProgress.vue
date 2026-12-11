<script setup>
import { ref, computed } from 'vue'
import { router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import UserAvatar from '@/Components/UserAvatar.vue'
import DatePicker from '@/Components/DatePicker.vue'
import SearchSelect from '@/Components/SearchSelect.vue'

const props = defineProps({
    employee:     Object,
    from:         String,
    to:           String,
    summary:      Object,
    hours_by_day: Object,
    tasks:        Array,
    daily_reports:Array,
    leaves:       Array,
    expenses:     Array,
    attendance:   Array,
    users:        Array,
})

const form    = ref({ from: props.from, to: props.to })
const activeTab = ref('overview')

const tabs = [
    { key: 'overview',      label: 'Overview',       icon: 'bi-grid' },
    { key: 'tasks',         label: 'Tasks',          icon: 'bi-check2-square' },
    { key: 'attendance',    label: 'Attendance',     icon: 'bi-clock' },
    { key: 'leave',         label: 'Leave',          icon: 'bi-calendar-x' },
    { key: 'expenses',      label: 'Expenses',       icon: 'bi-receipt' },
    { key: 'daily_reports', label: 'Daily Reports',  icon: 'bi-file-earmark-text' },
]

function applyFilters() {
    router.get(route('reports.employee-progress', props.employee.id), form.value)
}

function exportUrl() {
    const params = new URLSearchParams({ from: form.value.from, to: form.value.to })
    return route('reports.employee-progress.export', props.employee.id) + '?' + params.toString()
}

function goToEmployee(url) {
    if (url) router.visit(url)
}

const statusLabel = (s) => ({
    todo: 'To Do', in_progress: 'In Progress', in_review: 'In Review',
    qa_testing: 'QA Testing', done: 'Done',
}[s] ?? s)

const statusClass = (s) => ({
    todo:        'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400',
    in_progress: 'bg-blue-100 dark:bg-blue-900/30 text-blue-700 dark:text-blue-400',
    in_review:   'bg-amber-100 dark:bg-amber-900/30 text-amber-700 dark:text-amber-400',
    qa_testing:  'bg-purple-100 dark:bg-purple-900/30 text-purple-700 dark:text-purple-400',
    done:        'bg-emerald-100 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-400',
}[s] ?? 'bg-slate-100 text-slate-500')

const leaveStatusClass = (s) => ({
    pending:   'bg-amber-100 dark:bg-amber-900/30 text-amber-700 dark:text-amber-400',
    approved:  'bg-emerald-100 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-400',
    rejected:  'bg-rose-100 dark:bg-rose-900/30 text-rose-700 dark:text-rose-400',
    cancelled: 'bg-slate-100 dark:bg-slate-800 text-slate-500',
}[s] ?? 'bg-slate-100 text-slate-500')

const expenseStatusClass = (s) => ({
    pending:  'bg-amber-100 dark:bg-amber-900/30 text-amber-700 dark:text-amber-400',
    approved: 'bg-emerald-100 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-400',
    rejected: 'bg-rose-100 dark:bg-rose-900/30 text-rose-700 dark:text-rose-400',
}[s] ?? 'bg-slate-100 text-slate-500')

const sourceLabel = (s) => ({
    time_entries: 'Time Entry',
    daily_reports: 'Daily Report',
    both: 'Both',
}[s] ?? s)

const sourceClass = (s) => ({
    time_entries:  'bg-violet-100 dark:bg-violet-900/30 text-violet-700 dark:text-violet-400',
    daily_reports: 'bg-sky-100 dark:bg-sky-900/30 text-sky-700 dark:text-sky-400',
    both:          'bg-teal-100 dark:bg-teal-900/30 text-teal-700 dark:text-teal-400',
}[s] ?? 'bg-slate-100 text-slate-500')

const chartDays = computed(() => {
    const entries = Object.entries(props.hours_by_day || {})
    if (!entries.length) return []
    const max = Math.max(...entries.map(([, v]) => v), 0.1)
    return entries.map(([date, hours]) => ({
        date,
        label: new Date(date + 'T00:00:00').toLocaleDateString('en-US', { month: 'short', day: 'numeric' }),
        hours,
        pct: Math.round((hours / max) * 100),
    }))
})

const tabBadge = (key) => {
    if (key === 'tasks')         return props.tasks.length || null
    if (key === 'attendance')    return props.attendance.length || null
    if (key === 'leave')         return props.leaves.length || null
    if (key === 'expenses')      return props.expenses.length || null
    if (key === 'daily_reports') return props.daily_reports.length || null
    return null
}
</script>

<template>
    <AppLayout :title="employee.name + ' — Progress'">
        <div class="space-y-5">
            <!-- Header -->
            <div class="page-header">
                <div class="flex items-center gap-4">
                    <UserAvatar :src="employee.avatar_url" :name="employee.name" size="xl" />
                    <div>
                        <div class="flex items-center gap-1.5 text-xs text-slate-400 mb-1">
                            <a :href="route('reports.index')" class="hover:text-violet-600 transition-colors">Reports</a>
                            <i class="bi bi-chevron-right text-[10px]"></i>
                            <a :href="route('reports.employee-index')" class="hover:text-violet-600 transition-colors">Employees</a>
                            <i class="bi bi-chevron-right text-[10px]"></i>
                            <span>{{ employee.name }}</span>
                        </div>
                        <h1 class="page-title">{{ employee.name }}</h1>
                        <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">
                            {{ employee.job_title ?? employee.email }}
                            <span v-if="employee.department" class="text-slate-300 dark:text-slate-600 mx-1">·</span>
                            <span v-if="employee.department" class="text-slate-400">{{ employee.department }}</span>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Filters -->
            <div class="card p-4">
                <form @submit.prevent="applyFilters" class="flex flex-wrap gap-3 items-end">
                    <div>
                        <label class="form-label">From</label>
                        <DatePicker v-model="form.from" />
                    </div>
                    <div>
                        <label class="form-label">To</label>
                        <DatePicker v-model="form.to" />
                    </div>
                    <div>
                        <label class="form-label">Employee</label>
                        <SearchSelect
                            :model-value="employee.id"
                            :options="users.map(u => ({ value: u.id, label: u.name }))"
                            @update:model-value="url => goToEmployee(users.find(u => u.id === url)?.show_url)"
                        />
                    </div>
                    <button type="submit" class="btn-primary">Apply</button>
                    <a :href="exportUrl()" class="ml-auto btn-secondary btn-sm flex items-center gap-1.5">
                        <i class="bi bi-file-earmark-spreadsheet text-emerald-500"></i> Export Excel
                    </a>
                </form>
            </div>

            <!-- Summary cards row 1 -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                <div class="stat-card">
                    <span class="text-sm text-slate-500 dark:text-slate-400">Hours Logged</span>
                    <div class="text-3xl font-bold text-slate-900 dark:text-white mt-1">{{ summary.total_hours }}h</div>
                    <p v-if="summary.manual_hours > 0" class="text-xs text-slate-400 mt-1">{{ summary.manual_hours }}h manual</p>
                </div>
                <div class="stat-card">
                    <span class="text-sm text-slate-500 dark:text-slate-400">Tasks Worked</span>
                    <div class="text-3xl font-bold text-slate-900 dark:text-white mt-1">{{ summary.task_count }}</div>
                    <p class="text-xs text-slate-400 mt-1">{{ summary.reports_count }} daily reports</p>
                </div>
                <div class="stat-card">
                    <span class="text-sm text-slate-500 dark:text-slate-400">Avg / Day</span>
                    <div class="text-3xl font-bold text-violet-600 dark:text-violet-400 mt-1">{{ summary.avg_per_day }}h</div>
                </div>
                <div class="stat-card">
                    <span class="text-sm text-slate-500 dark:text-slate-400">Attendance</span>
                    <div class="text-3xl font-bold mt-1"
                         :class="summary.attendance_pct >= 90 ? 'text-emerald-600 dark:text-emerald-400' : summary.attendance_pct >= 70 ? 'text-amber-600 dark:text-amber-400' : 'text-rose-600 dark:text-rose-400'">
                        {{ summary.attendance_pct }}%
                    </div>
                    <p class="text-xs text-slate-400 mt-1">{{ summary.days_present }} / {{ summary.working_days }} days</p>
                </div>
            </div>

            <!-- Summary cards row 2 -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                <div class="stat-card">
                    <span class="text-sm text-slate-500 dark:text-slate-400">Office Hours</span>
                    <div class="text-3xl font-bold text-slate-900 dark:text-white mt-1">{{ summary.attendance_hours }}h</div>
                    <p class="text-xs text-slate-400 mt-1">from attendance records</p>
                </div>
                <div class="stat-card">
                    <span class="text-sm text-slate-500 dark:text-slate-400">Leave Taken</span>
                    <div class="text-3xl font-bold text-slate-900 dark:text-white mt-1">{{ summary.leave_days_approved }}<span class="text-base font-normal text-slate-400 ml-1">days</span></div>
                    <p v-if="summary.leave_pending > 0" class="text-xs text-amber-500 mt-1">{{ summary.leave_pending }} pending</p>
                    <p v-else class="text-xs text-slate-400 mt-1">approved</p>
                </div>
                <div class="stat-card">
                    <span class="text-sm text-slate-500 dark:text-slate-400">Expenses</span>
                    <div class="text-2xl font-bold text-slate-900 dark:text-white mt-1">{{ summary.expense_total }}</div>
                    <p v-if="summary.expense_pending > 0" class="text-xs text-amber-500 mt-1">{{ summary.expense_pending }} pending approval</p>
                    <p v-else class="text-xs text-slate-400 mt-1">approved amount</p>
                </div>
                <div class="stat-card">
                    <span class="text-sm text-slate-500 dark:text-slate-400">Total Activities</span>
                    <div class="text-3xl font-bold text-slate-900 dark:text-white mt-1">{{ tasks.length + daily_reports.length }}</div>
                    <p class="text-xs text-slate-400 mt-1">tasks + reports</p>
                </div>
            </div>

            <!-- Tabs -->
            <div class="border-b border-slate-200 dark:border-slate-700">
                <nav class="flex gap-1 overflow-x-auto pb-px">
                    <button v-for="tab in tabs" :key="tab.key"
                            @click="activeTab = tab.key"
                            class="flex items-center gap-1.5 px-4 py-2.5 text-sm font-medium whitespace-nowrap border-b-2 transition-colors"
                            :class="activeTab === tab.key
                                ? 'border-violet-600 text-violet-600 dark:text-violet-400'
                                : 'border-transparent text-slate-500 hover:text-slate-700 dark:hover:text-slate-300'">
                        <i :class="tab.icon" class="text-base"></i>
                        {{ tab.label }}
                        <span v-if="tabBadge(tab.key)"
                              class="text-[10px] font-semibold px-1.5 py-0.5 rounded-full"
                              :class="activeTab === tab.key ? 'bg-violet-100 dark:bg-violet-900/40 text-violet-700 dark:text-violet-300' : 'bg-slate-100 dark:bg-slate-700 text-slate-500'">
                            {{ tabBadge(tab.key) }}
                        </span>
                    </button>
                </nav>
            </div>

            <!-- ── Tab: Overview ──────────────────────────────────────────────── -->
            <template v-if="activeTab === 'overview'">
                <!-- Hours by day chart -->
                <div v-if="chartDays.length" class="card p-5">
                    <h2 class="font-semibold text-slate-900 dark:text-white mb-4">Hours Logged by Day</h2>
                    <div class="flex items-end gap-1.5 overflow-x-auto pb-2" style="min-height:80px">
                        <div v-for="day in chartDays" :key="day.date"
                             class="flex flex-col items-center gap-1 flex-shrink-0" style="min-width:32px">
                            <span class="text-[10px] text-slate-500">{{ day.hours }}h</span>
                            <div class="w-full rounded-t-sm bg-violet-500 dark:bg-violet-600 transition-all"
                                 :style="'height:' + Math.max(4, day.pct * 0.6) + 'px'"></div>
                            <span class="text-[9px] text-slate-400 rotate-45 origin-left mt-1 whitespace-nowrap">{{ day.label }}</span>
                        </div>
                    </div>
                </div>
                <div v-else class="card p-8 text-center">
                    <i class="bi bi-bar-chart text-4xl text-slate-200 dark:text-slate-700"></i>
                    <p class="text-sm text-slate-400 mt-2">No time entries in this period</p>
                </div>

                <!-- Quick activity summary -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div class="card p-4 cursor-pointer hover:border-violet-300 dark:hover:border-violet-700 transition-colors" @click="activeTab='tasks'">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-lg bg-violet-100 dark:bg-violet-900/30 flex items-center justify-center">
                                <i class="bi bi-check2-square text-violet-600 dark:text-violet-400 text-lg"></i>
                            </div>
                            <div>
                                <p class="font-semibold text-slate-900 dark:text-white">{{ tasks.length }} Tasks</p>
                                <p class="text-xs text-slate-500">{{ tasks.filter(t => t.source === 'both').length }} logged + reported</p>
                            </div>
                        </div>
                    </div>
                    <div class="card p-4 cursor-pointer hover:border-violet-300 dark:hover:border-violet-700 transition-colors" @click="activeTab='attendance'">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-lg bg-emerald-100 dark:bg-emerald-900/30 flex items-center justify-center">
                                <i class="bi bi-clock text-emerald-600 dark:text-emerald-400 text-lg"></i>
                            </div>
                            <div>
                                <p class="font-semibold text-slate-900 dark:text-white">{{ summary.days_present }} Days Present</p>
                                <p class="text-xs text-slate-500">{{ summary.attendance_hours }}h total office time</p>
                            </div>
                        </div>
                    </div>
                    <div class="card p-4 cursor-pointer hover:border-violet-300 dark:hover:border-violet-700 transition-colors" @click="activeTab='daily_reports'">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-lg bg-sky-100 dark:bg-sky-900/30 flex items-center justify-center">
                                <i class="bi bi-file-earmark-text text-sky-600 dark:text-sky-400 text-lg"></i>
                            </div>
                            <div>
                                <p class="font-semibold text-slate-900 dark:text-white">{{ daily_reports.length }} Reports</p>
                                <p class="text-xs text-slate-500">daily reports submitted</p>
                            </div>
                        </div>
                    </div>
                </div>
            </template>

            <!-- ── Tab: Tasks ──────────────────────────────────────────────────── -->
            <template v-else-if="activeTab === 'tasks'">
                <div class="card overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between flex-wrap gap-2">
                        <h2 class="font-semibold text-slate-900 dark:text-white">Tasks Worked On</h2>
                        <div class="flex items-center gap-3 text-xs text-slate-400">
                            <span class="flex items-center gap-1"><span class="inline-block w-2 h-2 rounded-full bg-violet-400"></span> Time Entry</span>
                            <span class="flex items-center gap-1"><span class="inline-block w-2 h-2 rounded-full bg-sky-400"></span> Daily Report</span>
                            <span class="flex items-center gap-1"><span class="inline-block w-2 h-2 rounded-full bg-teal-400"></span> Both</span>
                        </div>
                    </div>
                    <div v-if="tasks.length" class="divide-y divide-slate-50 dark:divide-slate-800/60">
                        <component :is="task.show_url ? 'a' : 'div'"
                                   v-for="task in tasks" :key="task.task_id ?? task.title"
                                   :href="task.show_url"
                                   class="flex items-start gap-3 px-5 py-3.5 hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors group">
                            <div class="w-2 h-2 rounded-full flex-shrink-0 mt-2" :style="'background:' + task.project_color"></div>
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span v-if="task.ticket_number" class="text-[10px] font-mono text-slate-400">{{ task.ticket_number }}</span>
                                    <p class="text-sm font-medium text-slate-900 dark:text-white truncate"
                                       :class="task.show_url ? 'group-hover:text-violet-600 dark:group-hover:text-violet-400 transition-colors' : ''">
                                        {{ task.title }}
                                    </p>
                                </div>
                                <div class="flex items-center gap-2 mt-0.5 flex-wrap">
                                    <p class="text-xs text-slate-500">{{ task.project_name }}</p>
                                    <span v-if="task.report_date" class="text-xs text-slate-400">· {{ task.report_date }}</span>
                                </div>
                                <!-- Hour breakdown -->
                                <div v-if="task.source === 'both'" class="flex items-center gap-3 mt-1">
                                    <span class="text-[10px] text-violet-600 dark:text-violet-400">{{ task.time_entry_hours }}h via timer</span>
                                    <span class="text-[10px] text-sky-600 dark:text-sky-400">{{ task.report_hours }}h via report</span>
                                </div>
                            </div>
                            <div class="flex items-center gap-2 flex-shrink-0">
                                <span v-if="task.status" class="text-xs px-2 py-0.5 rounded-full font-medium hidden sm:inline-flex" :class="statusClass(task.status)">{{ statusLabel(task.status) }}</span>
                                <span class="text-[10px] px-1.5 py-0.5 rounded font-medium" :class="sourceClass(task.source)">{{ sourceLabel(task.source) }}</span>
                                <div class="text-right min-w-[48px]">
                                    <p class="text-sm font-semibold text-slate-900 dark:text-white">{{ task.hours_logged }}h</p>
                                    <p v-if="task.estimated_hours" class="text-xs text-slate-400">est. {{ task.estimated_hours }}h</p>
                                </div>
                            </div>
                        </component>
                    </div>
                    <div v-else class="px-5 py-12 text-center">
                        <i class="bi bi-check2-square text-4xl text-slate-200 dark:text-slate-700"></i>
                        <p class="text-sm text-slate-400 mt-2">No tasks found in this period</p>
                    </div>
                </div>
            </template>

            <!-- ── Tab: Attendance ─────────────────────────────────────────────── -->
            <template v-else-if="activeTab === 'attendance'">
                <div class="card overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
                        <h2 class="font-semibold text-slate-900 dark:text-white">Attendance Records</h2>
                        <div class="flex items-center gap-4 text-xs text-slate-500">
                            <span>{{ summary.days_present }} present / {{ summary.working_days }} working days</span>
                            <span class="font-semibold"
                                  :class="summary.attendance_pct >= 90 ? 'text-emerald-600' : summary.attendance_pct >= 70 ? 'text-amber-600' : 'text-rose-600'">
                                {{ summary.attendance_pct }}%
                            </span>
                        </div>
                    </div>
                    <div v-if="attendance.length">
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead>
                                    <tr class="text-xs text-slate-400 uppercase tracking-wide border-b border-slate-100 dark:border-slate-800">
                                        <th class="px-5 py-2.5 text-left font-medium">Date</th>
                                        <th class="px-5 py-2.5 text-left font-medium">Clock In</th>
                                        <th class="px-5 py-2.5 text-left font-medium">Clock Out</th>
                                        <th class="px-5 py-2.5 text-left font-medium">Duration</th>
                                        <th class="px-5 py-2.5 text-left font-medium">Source</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-50 dark:divide-slate-800/60">
                                    <tr v-for="(rec, i) in attendance" :key="i"
                                        class="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                                        <td class="px-5 py-3 font-medium text-slate-900 dark:text-white">{{ rec.date }}</td>
                                        <td class="px-5 py-3 text-slate-700 dark:text-slate-300 font-mono">{{ rec.clock_in }}</td>
                                        <td class="px-5 py-3 font-mono" :class="rec.clock_out === '—' ? 'text-slate-400' : 'text-slate-700 dark:text-slate-300'">{{ rec.clock_out }}</td>
                                        <td class="px-5 py-3">
                                            <span class="font-semibold text-slate-900 dark:text-white">{{ rec.hours }}h</span>
                                            <span class="text-slate-400 ml-1 text-xs">{{ rec.duration }}</span>
                                        </td>
                                        <td class="px-5 py-3">
                                            <span class="text-xs px-2 py-0.5 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-500 capitalize">{{ rec.source }}</span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div v-else class="px-5 py-12 text-center">
                        <i class="bi bi-clock text-4xl text-slate-200 dark:text-slate-700"></i>
                        <p class="text-sm text-slate-400 mt-2">No attendance records in this period</p>
                    </div>
                </div>
            </template>

            <!-- ── Tab: Leave ──────────────────────────────────────────────────── -->
            <template v-else-if="activeTab === 'leave'">
                <div class="card overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
                        <h2 class="font-semibold text-slate-900 dark:text-white">Leave Requests</h2>
                        <div class="text-xs text-slate-500">
                            <span class="text-emerald-600 dark:text-emerald-400 font-semibold">{{ summary.leave_days_approved }}</span> days approved
                            <template v-if="summary.leave_pending > 0">
                                · <span class="text-amber-600 dark:text-amber-400 font-semibold">{{ summary.leave_pending }}</span> pending
                            </template>
                        </div>
                    </div>
                    <div v-if="leaves.length" class="divide-y divide-slate-50 dark:divide-slate-800/60">
                        <div v-for="leave in leaves" :key="leave.id" class="px-5 py-4">
                            <div class="flex items-start justify-between gap-4">
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="text-sm font-semibold text-slate-900 dark:text-white">{{ leave.type }}</span>
                                        <span class="text-xs px-2 py-0.5 rounded-full font-medium" :class="leaveStatusClass(leave.status)">{{ leave.status }}</span>
                                    </div>
                                    <p class="text-sm text-slate-500 mt-0.5">{{ leave.start_date }} — {{ leave.end_date }}</p>
                                    <p v-if="leave.reason" class="text-xs text-slate-400 mt-1">{{ leave.reason }}</p>
                                    <p v-if="leave.reviewer" class="text-xs text-slate-400 mt-1">Reviewed by {{ leave.reviewer }}</p>
                                </div>
                                <div class="text-right flex-shrink-0">
                                    <p class="text-lg font-bold text-slate-900 dark:text-white">{{ leave.days }}</p>
                                    <p class="text-xs text-slate-400">day(s)</p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div v-else class="px-5 py-12 text-center">
                        <i class="bi bi-calendar-x text-4xl text-slate-200 dark:text-slate-700"></i>
                        <p class="text-sm text-slate-400 mt-2">No leave requests in this period</p>
                    </div>
                </div>
            </template>

            <!-- ── Tab: Expenses ───────────────────────────────────────────────── -->
            <template v-else-if="activeTab === 'expenses'">
                <div class="card overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
                        <h2 class="font-semibold text-slate-900 dark:text-white">Expenses</h2>
                        <div class="text-xs text-slate-500">
                            Approved total: <span class="text-emerald-600 dark:text-emerald-400 font-semibold">{{ summary.expense_total }}</span>
                        </div>
                    </div>
                    <div v-if="expenses.length" class="divide-y divide-slate-50 dark:divide-slate-800/60">
                        <div v-for="expense in expenses" :key="expense.id" class="px-5 py-4">
                            <div class="flex items-start justify-between gap-4">
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="text-sm font-semibold text-slate-900 dark:text-white">{{ expense.title ?? expense.category }}</span>
                                        <span class="text-xs px-2 py-0.5 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-500">{{ expense.category }}</span>
                                        <span class="text-xs px-2 py-0.5 rounded-full font-medium" :class="expenseStatusClass(expense.status)">{{ expense.status }}</span>
                                    </div>
                                    <p class="text-sm text-slate-500 mt-0.5">{{ expense.expense_date }}</p>
                                    <p v-if="expense.description" class="text-xs text-slate-400 mt-1 truncate">{{ expense.description }}</p>
                                    <p v-if="expense.reviewer" class="text-xs text-slate-400 mt-1">Reviewed by {{ expense.reviewer }}</p>
                                </div>
                                <div class="text-right flex-shrink-0">
                                    <p class="text-lg font-bold text-slate-900 dark:text-white">{{ expense.amount }}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div v-else class="px-5 py-12 text-center">
                        <i class="bi bi-receipt text-4xl text-slate-200 dark:text-slate-700"></i>
                        <p class="text-sm text-slate-400 mt-2">No expenses in this period</p>
                    </div>
                </div>
            </template>

            <!-- ── Tab: Daily Reports ──────────────────────────────────────────── -->
            <template v-else-if="activeTab === 'daily_reports'">
                <div class="space-y-3">
                    <div v-if="daily_reports.length" v-for="r in daily_reports" :key="r.id" class="card overflow-hidden">
                        <div class="px-5 py-3.5 flex items-center justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <i class="bi bi-file-earmark-text text-slate-400 text-base flex-shrink-0"></i>
                                <div>
                                    <a :href="r.show_url" class="text-sm font-semibold text-slate-900 dark:text-white hover:text-violet-600 dark:hover:text-violet-400 transition-colors">{{ r.date }}</a>
                                    <p v-if="r.summary" class="text-xs text-slate-500 mt-0.5">{{ r.summary }}</p>
                                    <p v-if="r.blockers" class="text-xs text-rose-500 mt-0.5 flex items-center gap-1">
                                        <i class="bi bi-exclamation-circle text-xs"></i> {{ r.blockers }}
                                    </p>
                                </div>
                            </div>
                            <div class="text-right flex-shrink-0">
                                <p class="text-sm font-bold text-slate-900 dark:text-white">{{ r.total_hours }}h</p>
                                <p class="text-xs text-slate-400">{{ r.task_count }} task(s)</p>
                            </div>
                        </div>
                        <div v-if="r.tasks.length" class="border-t border-slate-50 dark:border-slate-800/60">
                            <div v-for="(t, ti) in r.tasks" :key="ti"
                                 class="flex items-start gap-3 px-5 py-2.5 text-xs"
                                 :class="ti < r.tasks.length - 1 ? 'border-b border-slate-50 dark:border-slate-800/40' : ''">
                                <i class="bi mt-0.5 flex-shrink-0"
                                   :class="t.is_blocked ? 'bi-exclamation-circle text-rose-400' : 'bi-dot text-slate-300'"></i>
                                <div class="flex-1 min-w-0">
                                    <span class="text-slate-700 dark:text-slate-300">{{ t.title }}</span>
                                    <span v-if="t.status" class="text-slate-400 ml-1">— {{ t.status }}</span>
                                </div>
                                <span v-if="t.hours" class="text-slate-500 font-medium flex-shrink-0">{{ t.hours }}h</span>
                            </div>
                        </div>
                    </div>
                    <div v-if="!daily_reports.length" class="card px-5 py-12 text-center">
                        <i class="bi bi-file-earmark-text text-4xl text-slate-200 dark:text-slate-700"></i>
                        <p class="text-sm text-slate-400 mt-2">No daily reports submitted in this period</p>
                    </div>
                </div>
            </template>
        </div>
    </AppLayout>
</template>
