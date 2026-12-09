<script setup>
import { ref, computed } from 'vue'
import { router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import UserAvatar from '@/Components/UserAvatar.vue'
import DatePicker from '@/Components/DatePicker.vue'
import SearchSelect from '@/Components/SearchSelect.vue'

const props = defineProps({
    project: Object,
    from: String,
    to: String,
    summary: Object,
    tasks: Array,
    hours_by_day: Object,
    by_member: Array,
    projects: Array,
})

const form = ref({ from: props.from, to: props.to })
const expandedTask = ref(null)

function applyFilters() {
    router.get(route('reports.project-progress', props.project.id), form.value)
}

function exportUrl(type) {
    const params = new URLSearchParams({ from: form.value.from, to: form.value.to })
    return route('reports.project-progress.export.' + type, props.project.id) + '?' + params.toString()
}

function goToProject(url) {
    if (url) router.visit(url)
}

const toggleTask = (id) => {
    expandedTask.value = expandedTask.value === id ? null : id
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

const burnRateClass = computed(() => {
    const r = props.summary.burn_rate
    if (r === null) return 'text-slate-500'
    if (r > 100) return 'text-rose-600 dark:text-rose-400'
    if (r > 80) return 'text-amber-600 dark:text-amber-400'
    return 'text-emerald-600 dark:text-emerald-400'
})

// Bar chart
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
    <AppLayout :title="project.name + ' — Progress'">
        <div class="space-y-6">
            <!-- Header -->
            <div class="page-header">
                <div>
                    <div class="flex items-center gap-1.5 text-xs text-slate-400 mb-1">
                        <a :href="route('reports.index')" class="hover:text-violet-600 transition-colors">Reports</a>
                        <i class="bi bi-chevron-right text-[10px]"></i>
                        <a :href="route('reports.projects')" class="hover:text-violet-600 transition-colors">Projects</a>
                        <i class="bi bi-chevron-right text-[10px]"></i>
                        <span>{{ project.name }}</span>
                    </div>
                    <div class="flex items-center gap-3">
                        <div class="w-3 h-3 rounded-full flex-shrink-0" :style="'background:' + project.color"></div>
                        <h1 class="page-title">{{ project.name }}</h1>
                    </div>
                    <p v-if="project.due_date" class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">Due {{ project.due_date }}</p>
                </div>
                <a :href="project.show_url" class="btn-secondary btn-sm">View Project</a>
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
                        <label class="form-label">Project</label>
                        <SearchSelect
                            :model-value="project.id"
                            :options="projects.map(p => ({ value: p.id, label: p.name }))"
                            @update:model-value="url => goToProject(projects.find(p => p.id === url)?.show_url)"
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
                    <p v-if="summary.estimated_hours" class="text-xs text-slate-400 mt-1">of {{ summary.estimated_hours }}h est.</p>
                </div>
                <div class="stat-card">
                    <span class="text-sm text-slate-500 dark:text-slate-400">Burn Rate</span>
                    <div class="text-3xl font-bold mt-1" :class="burnRateClass">
                        {{ summary.burn_rate !== null ? summary.burn_rate + '%' : '—' }}
                    </div>
                    <p class="text-xs text-slate-400 mt-1">hours vs estimate</p>
                </div>
                <div class="stat-card">
                    <span class="text-sm text-slate-500 dark:text-slate-400">Task Completion</span>
                    <div class="text-3xl font-bold text-slate-900 dark:text-white mt-1">{{ summary.completion_pct }}%</div>
                    <p class="text-xs text-slate-400 mt-1">{{ summary.tasks_done }} / {{ summary.tasks_total }} done</p>
                </div>
                <div class="stat-card">
                    <span class="text-sm text-slate-500 dark:text-slate-400">In Progress</span>
                    <div class="text-3xl font-bold text-blue-600 dark:text-blue-400 mt-1">{{ summary.tasks_in_progress }}</div>
                    <p class="text-xs text-slate-400 mt-1">{{ summary.tasks_todo }} todo</p>
                </div>
            </div>

            <!-- Task completion progress bar -->
            <div class="card p-5">
                <div class="flex items-center justify-between mb-2">
                    <h2 class="font-semibold text-slate-900 dark:text-white text-sm">Overall Completion</h2>
                    <span class="text-sm font-semibold text-slate-900 dark:text-white">{{ summary.completion_pct }}%</span>
                </div>
                <div class="h-2.5 bg-slate-100 dark:bg-slate-800 rounded-full overflow-hidden">
                    <div class="h-2.5 rounded-full bg-emerald-500 transition-all"
                         :style="'width:' + summary.completion_pct + '%'"></div>
                </div>
                <div class="flex justify-between text-xs text-slate-400 mt-1.5">
                    <span>{{ summary.tasks_done }} completed</span>
                    <span>{{ summary.tasks_in_progress }} in progress</span>
                    <span>{{ summary.tasks_todo }} todo</span>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- Hours by day chart -->
                <div v-if="chartDays.length" class="card p-5 lg:col-span-2">
                    <h2 class="font-semibold text-slate-900 dark:text-white mb-4">Hours by Day</h2>
                    <div class="flex items-end gap-1.5 overflow-x-auto pb-2" style="min-height:80px">
                        <div v-for="day in chartDays" :key="day.date"
                             class="flex flex-col items-center gap-1 flex-shrink-0" style="min-width:32px">
                            <span class="text-[10px] text-slate-500">{{ day.hours }}h</span>
                            <div class="w-full rounded-t-sm transition-all"
                                 :style="'height:' + Math.max(4, day.pct * 0.6) + 'px; background:' + project.color"></div>
                            <span class="text-[9px] text-slate-400 rotate-45 origin-left mt-1 whitespace-nowrap">{{ day.label }}</span>
                        </div>
                    </div>
                </div>

                <!-- Hours by member -->
                <div v-if="by_member.length" class="card p-5">
                    <h2 class="font-semibold text-slate-900 dark:text-white mb-4">By Member</h2>
                    <div class="space-y-3">
                        <div v-for="m in by_member" :key="m.name" class="flex items-center gap-3">
                            <UserAvatar :src="m.avatar_url" :name="m.name" size="sm" />
                            <div class="flex-1 min-w-0">
                                <p class="text-xs font-medium text-slate-900 dark:text-white truncate">{{ m.name }}</p>
                                <div class="h-1.5 bg-slate-100 dark:bg-slate-800 rounded-full mt-1">
                                    <div class="h-1.5 rounded-full"
                                         :style="'width:' + (by_member[0]?.hours > 0 ? Math.round(m.hours / by_member[0].hours * 100) : 0) + '%; background:' + project.color"></div>
                                </div>
                            </div>
                            <span class="text-xs font-semibold text-slate-900 dark:text-white flex-shrink-0">{{ m.hours }}h</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Task list -->
            <div class="card overflow-hidden">
                <div class="px-5 py-3.5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
                    <h2 class="font-semibold text-slate-900 dark:text-white">Tasks</h2>
                    <span class="text-xs text-slate-500">{{ tasks.length }} task(s)</span>
                </div>
                <div v-if="tasks.length" class="divide-y divide-slate-50 dark:divide-slate-800/60">
                    <div v-for="task in tasks" :key="task.id">
                        <!-- Task row -->
                        <div class="px-5 py-3.5 hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors cursor-pointer"
                             @click="toggleTask(task.id)">
                            <div class="flex items-center gap-4">
                                <i class="bi text-slate-400 text-xs flex-shrink-0 transition-transform"
                                   :class="expandedTask === task.id ? 'bi-chevron-down' : 'bi-chevron-right'"></i>
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span v-if="task.ticket_number" class="text-[10px] font-mono text-slate-400">{{ task.ticket_number }}</span>
                                        <a :href="task.show_url" @click.stop
                                           class="text-sm font-medium text-slate-900 dark:text-white hover:text-violet-600 dark:hover:text-violet-400 transition-colors truncate">
                                            {{ task.title }}
                                        </a>
                                    </div>
                                    <!-- Assignee avatars -->
                                    <div v-if="task.assignees.length" class="flex items-center gap-1 mt-1.5">
                                        <UserAvatar v-for="a in task.assignees.slice(0, 5)" :key="a.id"
                                                    :src="a.avatar_url" :name="a.name" size="xs" />
                                        <span v-if="task.assignees.length > 5" class="text-[10px] text-slate-400 ml-1">+{{ task.assignees.length - 5 }}</span>
                                    </div>
                                </div>
                                <div class="flex items-center gap-4 flex-shrink-0">
                                    <span class="text-xs px-2 py-0.5 rounded-full font-medium hidden sm:inline-flex" :class="statusClass(task.status)">{{ statusLabel(task.status) }}</span>
                                    <!-- Burn bar -->
                                    <div v-if="task.estimated_hours && task.hours_logged > 0" class="hidden sm:block w-20">
                                        <div class="flex justify-between text-[10px] text-slate-400 mb-0.5">
                                            <span>{{ task.hours_logged }}h</span>
                                            <span>{{ task.burn_pct }}%</span>
                                        </div>
                                        <div class="h-1 bg-slate-100 dark:bg-slate-800 rounded-full overflow-hidden">
                                            <div class="h-1 rounded-full transition-all"
                                                 :class="task.burn_pct > 100 ? 'bg-rose-500' : task.burn_pct > 80 ? 'bg-amber-500' : 'bg-emerald-500'"
                                                 :style="'width:' + Math.min(100, task.burn_pct) + '%'"></div>
                                        </div>
                                    </div>
                                    <div v-else class="text-sm font-semibold text-slate-900 dark:text-white">
                                        {{ task.hours_logged }}h
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Expanded: assignee breakdown -->
                        <div v-if="expandedTask === task.id && task.assignees.length" class="bg-slate-50 dark:bg-slate-800/40 px-5 py-3 border-t border-slate-100 dark:border-slate-800">
                            <p class="text-xs font-medium text-slate-500 uppercase tracking-wide mb-2">Hours by assignee</p>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <div v-for="a in task.assignees" :key="a.id" class="flex items-center gap-2.5">
                                    <UserAvatar :src="a.avatar_url" :name="a.name" size="sm" />
                                    <span class="text-sm text-slate-700 dark:text-slate-300 flex-1 min-w-0 truncate">{{ a.name }}</span>
                                    <span class="text-sm font-semibold text-slate-900 dark:text-white flex-shrink-0">{{ a.hours }}h</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div v-else class="px-5 py-10 text-center">
                    <p class="text-sm text-slate-400">No tasks found for this project.</p>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
