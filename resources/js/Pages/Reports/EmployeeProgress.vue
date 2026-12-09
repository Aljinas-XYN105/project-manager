<script setup>
import { ref, computed } from 'vue'
import { router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import UserAvatar from '@/Components/UserAvatar.vue'
import DatePicker from '@/Components/DatePicker.vue'
import SearchSelect from '@/Components/SearchSelect.vue'

const props = defineProps({
    employee: Object,
    from: String,
    to: String,
    summary: Object,
    hours_by_day: Object,
    tasks: Array,
    daily_reports: Array,
    users: Array,
})

const form = ref({ from: props.from, to: props.to })

function applyFilters() {
    router.get(route('reports.employee-progress', props.employee.id), form.value)
}

function exportUrl(type) {
    const params = new URLSearchParams({ from: form.value.from, to: form.value.to })
    return route('reports.employee-progress.export.' + type, props.employee.id) + '?' + params.toString()
}

function goToEmployee(url) {
    if (url) router.visit(url)
}

const statusLabel = (s) => ({
    todo: 'To Do', in_progress: 'In Progress', in_review: 'In Review',
    qa_testing: 'QA', done: 'Done',
}[s] ?? s)

const statusClass = (s) => ({
    todo:        'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400',
    in_progress: 'bg-blue-100 dark:bg-blue-900/30 text-blue-700 dark:text-blue-400',
    in_review:   'bg-amber-100 dark:bg-amber-900/30 text-amber-700 dark:text-amber-400',
    qa_testing:  'bg-purple-100 dark:bg-purple-900/30 text-purple-700 dark:text-purple-400',
    done:        'bg-emerald-100 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-400',
}[s] ?? 'bg-slate-100 text-slate-500')

// Bar chart: scale hours_by_day bars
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
</script>

<template>
    <AppLayout :title="employee.name + ' — Progress'">
        <div class="space-y-6">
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
                        <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">{{ employee.job_title ?? employee.email }}</p>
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

                    <div class="ml-auto flex gap-2">
                        <a :href="exportUrl('pdf')" target="_blank"
                           class="btn-secondary btn-sm flex items-center gap-1.5">
                            <i class="bi bi-file-earmark-pdf text-rose-500"></i> PDF
                        </a>
                        <a :href="exportUrl('csv')"
                           class="btn-secondary btn-sm flex items-center gap-1.5">
                            <i class="bi bi-file-earmark-spreadsheet text-emerald-500"></i> Excel / CSV
                        </a>
                    </div>
                </form>
            </div>

            <!-- Summary cards -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                <div class="stat-card">
                    <span class="text-sm text-slate-500 dark:text-slate-400">Hours Logged</span>
                    <div class="text-3xl font-bold text-slate-900 dark:text-white mt-1">{{ summary.total_hours }}h</div>
                </div>
                <div class="stat-card">
                    <span class="text-sm text-slate-500 dark:text-slate-400">Tasks Worked</span>
                    <div class="text-3xl font-bold text-slate-900 dark:text-white mt-1">{{ summary.task_count }}</div>
                </div>
                <div class="stat-card">
                    <span class="text-sm text-slate-500 dark:text-slate-400">Avg / Day</span>
                    <div class="text-3xl font-bold text-violet-600 dark:text-violet-400 mt-1">{{ summary.avg_per_day }}h</div>
                </div>
                <div class="stat-card">
                    <span class="text-sm text-slate-500 dark:text-slate-400">Daily Reports</span>
                    <div class="text-3xl font-bold text-slate-900 dark:text-white mt-1">{{ summary.reports_count }}</div>
                </div>
            </div>

            <!-- Hours by day chart -->
            <div v-if="chartDays.length" class="card p-5">
                <h2 class="font-semibold text-slate-900 dark:text-white mb-4">Hours by Day</h2>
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

            <!-- Tasks worked on -->
            <div class="card overflow-hidden">
                <div class="px-5 py-3.5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
                    <h2 class="font-semibold text-slate-900 dark:text-white">Tasks Worked On</h2>
                    <span class="text-xs text-slate-500">{{ tasks.length }} task(s)</span>
                </div>
                <div v-if="tasks.length" class="divide-y divide-slate-50 dark:divide-slate-800/60">
                    <a v-for="task in tasks" :key="task.task_id"
                       :href="task.show_url"
                       class="flex items-center gap-4 px-5 py-3.5 hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors group">
                        <div class="w-2 h-2 rounded-full flex-shrink-0" :style="'background:' + task.project_color"></div>
                        <div class="flex-1 min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span v-if="task.ticket_number" class="text-[10px] font-mono text-slate-400">{{ task.ticket_number }}</span>
                                <p class="text-sm font-medium text-slate-900 dark:text-white truncate group-hover:text-violet-600 dark:group-hover:text-violet-400 transition-colors">{{ task.title }}</p>
                            </div>
                            <p class="text-xs text-slate-500 mt-0.5">{{ task.project_name }}</p>
                        </div>
                        <div class="flex items-center gap-3 flex-shrink-0">
                            <span class="text-xs px-2 py-0.5 rounded-full font-medium" :class="statusClass(task.status)">{{ statusLabel(task.status) }}</span>
                            <div class="text-right">
                                <p class="text-sm font-semibold text-slate-900 dark:text-white">{{ task.hours_logged }}h</p>
                                <p v-if="task.estimated_hours" class="text-xs text-slate-400">est. {{ task.estimated_hours }}h</p>
                            </div>
                        </div>
                    </a>
                </div>
                <div v-else class="px-5 py-10 text-center">
                    <p class="text-sm text-slate-400">No time entries found in this period.</p>
                </div>
            </div>

            <!-- Daily reports -->
            <div v-if="daily_reports.length" class="card overflow-hidden">
                <div class="px-5 py-3.5 border-b border-slate-100 dark:border-slate-800">
                    <h2 class="font-semibold text-slate-900 dark:text-white">Daily Reports Submitted</h2>
                </div>
                <div class="divide-y divide-slate-50 dark:divide-slate-800/60">
                    <a v-for="r in daily_reports" :key="r.id"
                       :href="r.show_url"
                       class="flex items-center gap-4 px-5 py-3 hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors group">
                        <i class="bi bi-file-earmark-text text-slate-400 text-base flex-shrink-0"></i>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-medium text-slate-900 dark:text-white group-hover:text-violet-600 dark:group-hover:text-violet-400 transition-colors">{{ r.date }}</p>
                            <p v-if="r.summary" class="text-xs text-slate-500 truncate mt-0.5">{{ r.summary }}</p>
                        </div>
                        <div class="text-right flex-shrink-0">
                            <p class="text-sm font-semibold text-slate-900 dark:text-white">{{ r.total_hours }}h</p>
                            <p class="text-xs text-slate-400">{{ r.task_count }} task(s)</p>
                        </div>
                    </a>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
