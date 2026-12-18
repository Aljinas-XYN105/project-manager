<script setup>
import { ref, computed } from 'vue'
import { router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import UserAvatar from '@/Components/UserAvatar.vue'
import DatePicker from '@/Components/DatePicker.vue'
import SearchSelect from '@/Components/SearchSelect.vue'

const props = defineProps({
    project:     Object,
    from:        String,
    to:          String,
    summary:     Object,
    tasks:       Array,
    hours_by_day:Object,
    by_member:   Array,
    projects:    Array,
})

const form        = ref({ from: props.from, to: props.to })
const expandedTask = ref(null)
const activeTab   = ref('tasks')

const tabs = [
    { key: 'tasks',   label: 'Tasks',      icon: 'bi-check2-square' },
    { key: 'members', label: 'Members',    icon: 'bi-people' },
    { key: 'overview',label: 'Overview',   icon: 'bi-grid' },
]

function applyFilters() {
    router.get(route('reports.project-progress', props.project.id), form.value)
}
function exportUrl() {
    return route('reports.project-progress.export', props.project.id) + '?' + new URLSearchParams({ from: form.value.from, to: form.value.to })
}
function goToProject(url) { if (url) router.visit(url) }
const toggleTask = (id) => { expandedTask.value = expandedTask.value === id ? null : id }

const statusLabel = (s) => ({ todo:'To Do', in_progress:'In Progress', in_review:'In Review', qa_testing:'QA', done:'Done' }[s] ?? s)
const statusClass = (s) => ({
    todo:        'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400',
    in_progress: 'bg-blue-100 dark:bg-blue-900/30 text-blue-700 dark:text-blue-400',
    in_review:   'bg-amber-100 dark:bg-amber-900/30 text-amber-700 dark:text-amber-400',
    qa_testing:  'bg-purple-100 dark:bg-purple-900/30 text-purple-700 dark:text-purple-400',
    done:        'bg-emerald-100 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-400',
}[s] ?? 'bg-slate-100 text-slate-500')

const priorityClass = (p) => ({
    critical: 'text-rose-600 dark:text-rose-400',
    high:     'text-orange-600 dark:text-orange-400',
    medium:   'text-amber-600 dark:text-amber-400',
    low:      'text-slate-400',
}[p] ?? 'text-slate-400')
const priorityIcon = (p) => ({ critical:'bi-exclamation-octagon-fill', high:'bi-arrow-up-circle-fill', medium:'bi-dash-circle-fill', low:'bi-arrow-down-circle-fill' }[p] ?? 'bi-circle')
const priorityLabel = (p) => ({ critical:'Critical', high:'High', medium:'Medium', low:'Low' }[p] ?? p)

const burnRateClass = computed(() => {
    const r = props.summary.burn_rate
    if (r === null) return 'text-slate-500'
    if (r > 100) return 'text-rose-600 dark:text-rose-400'
    if (r > 80)  return 'text-amber-600 dark:text-amber-400'
    return 'text-emerald-600 dark:text-emerald-400'
})

const statusColor = (s) => ({ planning:'bg-slate-400', active:'bg-emerald-500', on_hold:'bg-amber-500', completed:'bg-violet-500', archived:'bg-slate-300' }[s] ?? 'bg-slate-400')

const chartDays = computed(() => {
    const entries = Object.entries(props.hours_by_day || {})
    if (!entries.length) return []
    const max = Math.max(...entries.map(([,v]) => v), 0.1)
    return entries.map(([date, hours]) => ({
        date, hours,
        label: new Date(date + 'T00:00:00').toLocaleDateString('en-US', { month:'short', day:'numeric' }),
        pct:   Math.round((hours / max) * 100),
    }))
})

const priorityBreakdown = computed(() => {
    const pc = props.summary.priority_counts || {}
    return [
        { label: 'Critical', count: pc.critical || 0, cls: 'bg-rose-500' },
        { label: 'High',     count: pc.high     || 0, cls: 'bg-orange-500' },
        { label: 'Medium',   count: pc.medium   || 0, cls: 'bg-amber-500' },
        { label: 'Low',      count: pc.low      || 0, cls: 'bg-slate-400' },
    ].filter(r => r.count > 0)
})
</script>

<template>
    <AppLayout :title="project.name + ' — Progress'">
        <div class="space-y-5">
            <!-- Header -->
            <div class="page-header">
                <div class="flex items-center gap-3 flex-1 min-w-0">
                    <div class="w-4 h-4 rounded-full flex-shrink-0" :style="'background:' + project.color"></div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5 text-xs text-slate-400 mb-0.5">
                            <a :href="route('reports.index')" class="hover:text-violet-600 transition-colors">Reports</a>
                            <i class="bi bi-chevron-right text-[10px]"></i>
                            <a :href="route('reports.projects')" class="hover:text-violet-600 transition-colors">Projects</a>
                            <i class="bi bi-chevron-right text-[10px]"></i>
                            <span>{{ project.name }}</span>
                        </div>
                        <h1 class="page-title">{{ project.name }}</h1>
                        <div class="flex items-center gap-3 mt-0.5 flex-wrap text-xs text-slate-500">
                            <span v-if="project.team_name"><i class="bi bi-people mr-1"></i>{{ project.team_name }}</span>
                            <span v-if="project.owner_name"><i class="bi bi-person mr-1"></i>{{ project.owner_name }}</span>
                            <span v-if="project.due_date" :class="project.is_overdue ? 'text-rose-500' : ''">
                                <i class="bi bi-calendar3 mr-1"></i>Due {{ project.due_date }}
                                <span v-if="project.is_overdue" class="ml-1 font-semibold">(Overdue)</span>
                                <span v-else-if="project.days_until_due !== null && project.days_until_due <= 7" class="ml-1 text-amber-500">
                                    ({{ project.days_until_due }} days)
                                </span>
                            </span>
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-medium bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 capitalize">
                                {{ project.status?.replace('_', ' ') }}
                            </span>
                        </div>
                    </div>
                </div>
                <div class="flex items-center gap-2 flex-shrink-0">
                    <a :href="project.show_url" class="btn-secondary btn-sm">View Project</a>
                    <a :href="exportUrl()" class="btn-secondary btn-sm flex items-center gap-1.5">
                        <i class="bi bi-file-earmark-spreadsheet text-emerald-500"></i> Export Excel
                    </a>
                </div>
            </div>

            <!-- Description -->
            <div v-if="project.description" class="card p-4">
                <p class="text-sm text-slate-600 dark:text-slate-400">{{ project.description }}</p>
            </div>

            <!-- Filters -->
            <div class="card p-4">
                <form @submit.prevent="applyFilters" class="flex flex-wrap gap-3 items-end">
                    <div><label class="form-label">From</label><DatePicker v-model="form.from" /></div>
                    <div><label class="form-label">To</label><DatePicker v-model="form.to" /></div>
                    <div class="w-full sm:w-64 min-w-0">
                        <label class="form-label">Project</label>
                        <SearchSelect :model-value="project.id" :options="projects.map(p => ({ value: p.id, label: p.name }))"
                            @update:model-value="url => goToProject(projects.find(p => p.id === url)?.show_url)" />
                    </div>
                    <button type="submit" class="btn-primary">Apply</button>
                </form>
            </div>

            <!-- Summary cards row 1 -->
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
                    <span class="text-sm text-slate-500 dark:text-slate-400">Completion</span>
                    <div class="text-3xl font-bold text-slate-900 dark:text-white mt-1">{{ summary.completion_pct }}%</div>
                    <p class="text-xs text-slate-400 mt-1">{{ summary.tasks_done }} / {{ summary.tasks_total }} done</p>
                </div>
                <div class="stat-card">
                    <span class="text-sm text-slate-500 dark:text-slate-400">In Progress</span>
                    <div class="text-3xl font-bold text-blue-600 dark:text-blue-400 mt-1">{{ summary.tasks_in_progress }}</div>
                    <p class="text-xs text-slate-400 mt-1">{{ summary.tasks_todo }} todo · {{ summary.tasks_done }} done</p>
                </div>
            </div>

            <!-- Summary cards row 2 -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                <div class="stat-card">
                    <span class="text-sm text-slate-500 dark:text-slate-400">Overdue Tasks</span>
                    <div class="text-3xl font-bold mt-1" :class="summary.overdue_tasks > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-white'">{{ summary.overdue_tasks }}</div>
                    <p class="text-xs text-slate-400 mt-1">past due date</p>
                </div>
                <div class="stat-card">
                    <span class="text-sm text-slate-500 dark:text-slate-400">Active Members</span>
                    <div class="text-3xl font-bold text-slate-900 dark:text-white mt-1">{{ summary.members_active }}</div>
                    <p class="text-xs text-slate-400 mt-1">logged time in period</p>
                </div>
                <div class="stat-card">
                    <span class="text-sm text-slate-500 dark:text-slate-400">Subtasks</span>
                    <div class="text-3xl font-bold text-slate-900 dark:text-white mt-1">{{ summary.subtasks_total }}</div>
                    <p class="text-xs text-slate-400 mt-1">across all tasks</p>
                </div>
                <div class="stat-card" v-if="project.budget">
                    <span class="text-sm text-slate-500 dark:text-slate-400">Budget</span>
                    <div class="text-2xl font-bold text-slate-900 dark:text-white mt-1">${{ project.budget }}</div>
                    <p class="text-xs text-slate-400 mt-1">est. used: ${{ project.budget_used }}</p>
                </div>
                <div class="stat-card" v-else>
                    <span class="text-sm text-slate-500 dark:text-slate-400">Total Tasks</span>
                    <div class="text-3xl font-bold text-slate-900 dark:text-white mt-1">{{ summary.tasks_total }}</div>
                    <p class="text-xs text-slate-400 mt-1">{{ summary.tasks_done }} completed</p>
                </div>
            </div>

            <!-- Progress bar + Priority breakdown -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <div class="card p-5 lg:col-span-2">
                    <div class="flex items-center justify-between mb-3">
                        <h2 class="font-semibold text-slate-900 dark:text-white text-sm">Overall Completion</h2>
                        <span class="text-sm font-semibold text-slate-900 dark:text-white">{{ summary.completion_pct }}%</span>
                    </div>
                    <!-- Segmented progress bar -->
                    <div class="h-3 bg-slate-100 dark:bg-slate-800 rounded-full overflow-hidden flex gap-0.5">
                        <div class="h-full rounded-l-full bg-emerald-500 transition-all" :style="'width:' + (summary.tasks_total > 0 ? summary.tasks_done / summary.tasks_total * 100 : 0) + '%'"></div>
                        <div class="h-full bg-blue-400 transition-all" :style="'width:' + (summary.tasks_total > 0 ? summary.tasks_in_progress / summary.tasks_total * 100 : 0) + '%'"></div>
                    </div>
                    <div class="flex gap-4 mt-2 text-xs text-slate-500">
                        <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-emerald-500 inline-block"></span> {{ summary.tasks_done }} done</span>
                        <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-blue-400 inline-block"></span> {{ summary.tasks_in_progress }} in progress</span>
                        <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-slate-200 dark:bg-slate-700 inline-block"></span> {{ summary.tasks_todo }} todo</span>
                        <span v-if="summary.overdue_tasks" class="flex items-center gap-1 text-rose-500 ml-auto"><i class="bi bi-exclamation-circle"></i> {{ summary.overdue_tasks }} overdue</span>
                    </div>
                </div>
                <div class="card p-5" v-if="priorityBreakdown.length">
                    <h2 class="font-semibold text-slate-900 dark:text-white text-sm mb-3">By Priority</h2>
                    <div class="space-y-2">
                        <div v-for="p in priorityBreakdown" :key="p.label" class="flex items-center gap-2">
                            <span class="text-xs text-slate-500 w-14">{{ p.label }}</span>
                            <div class="flex-1 h-2 bg-slate-100 dark:bg-slate-800 rounded-full overflow-hidden">
                                <div class="h-2 rounded-full" :class="p.cls" :style="'width:' + (summary.tasks_total > 0 ? p.count / summary.tasks_total * 100 : 0) + '%'"></div>
                            </div>
                            <span class="text-xs font-semibold text-slate-700 dark:text-slate-300 w-5 text-right">{{ p.count }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Hours chart + Members -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <div v-if="chartDays.length" class="card p-5 lg:col-span-2">
                    <h2 class="font-semibold text-slate-900 dark:text-white mb-4">Hours by Day</h2>
                    <div class="flex items-end gap-1.5 overflow-x-auto pb-2" style="min-height:80px">
                        <div v-for="day in chartDays" :key="day.date" class="flex flex-col items-center gap-1 flex-shrink-0" style="min-width:32px">
                            <span class="text-[10px] text-slate-500">{{ day.hours }}h</span>
                            <div class="w-full rounded-t-sm transition-all" :style="'height:' + Math.max(4, day.pct * 0.6) + 'px; background:' + project.color"></div>
                            <span class="text-[9px] text-slate-400 rotate-45 origin-left mt-1 whitespace-nowrap">{{ day.label }}</span>
                        </div>
                    </div>
                </div>
                <div class="card p-5" v-if="by_member.length">
                    <h2 class="font-semibold text-slate-900 dark:text-white mb-4">Hours by Member</h2>
                    <div class="space-y-3">
                        <div v-for="m in by_member" :key="m.name" class="flex items-center gap-3">
                            <UserAvatar :src="m.avatar_url" :name="m.name" size="sm" />
                            <div class="flex-1 min-w-0">
                                <a :href="m.progress_url" class="text-xs font-medium text-slate-900 dark:text-white hover:text-violet-600 dark:hover:text-violet-400 transition-colors truncate block">{{ m.name }}</a>
                                <div class="h-1.5 bg-slate-100 dark:bg-slate-800 rounded-full mt-1">
                                    <div class="h-1.5 rounded-full" :style="'width:' + (by_member[0]?.hours > 0 ? Math.round(m.hours / by_member[0].hours * 100) : 0) + '%; background:' + project.color"></div>
                                </div>
                            </div>
                            <span class="text-xs font-semibold text-slate-900 dark:text-white flex-shrink-0">{{ m.hours }}h</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tabs -->
            <div class="border-b border-slate-200 dark:border-slate-700">
                <nav class="flex gap-1">
                    <button v-for="tab in tabs" :key="tab.key" @click="activeTab = tab.key"
                            class="flex items-center gap-1.5 px-4 py-2.5 text-sm font-medium border-b-2 transition-colors"
                            :class="activeTab === tab.key ? 'border-violet-600 text-violet-600 dark:text-violet-400' : 'border-transparent text-slate-500 hover:text-slate-700 dark:hover:text-slate-300'">
                        <i :class="tab.icon" class="text-base"></i> {{ tab.label }}
                    </button>
                </nav>
            </div>

            <!-- Tasks tab -->
            <template v-if="activeTab === 'tasks'">
                <div class="card overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
                        <h2 class="font-semibold text-slate-900 dark:text-white">Tasks</h2>
                        <span class="text-xs text-slate-500">{{ tasks.length }} task(s)</span>
                    </div>
                    <div v-if="tasks.length" class="divide-y divide-slate-50 dark:divide-slate-800/60">
                        <div v-for="task in tasks" :key="task.id">
                            <div class="px-5 py-3.5 hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors cursor-pointer" @click="toggleTask(task.id)">
                                <div class="flex items-center gap-3">
                                    <i class="bi text-slate-400 text-xs flex-shrink-0 transition-transform"
                                       :class="expandedTask === task.id ? 'bi-chevron-down' : 'bi-chevron-right'"></i>
                                    <i class="flex-shrink-0 text-xs" :class="[priorityIcon(task.priority), priorityClass(task.priority)]"></i>
                                    <div class="flex-1 min-w-0">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span v-if="task.ticket_number" class="text-[10px] font-mono text-slate-400">{{ task.ticket_number }}</span>
                                            <a :href="task.show_url" @click.stop class="text-sm font-medium text-slate-900 dark:text-white hover:text-violet-600 dark:hover:text-violet-400 transition-colors truncate">{{ task.title }}</a>
                                            <span v-if="task.is_overdue" class="text-[10px] px-1.5 py-0.5 rounded bg-rose-100 dark:bg-rose-900/30 text-rose-600 dark:text-rose-400 font-medium">Overdue</span>
                                            <span v-if="task.subtask_count > 0" class="text-[10px] text-slate-400"><i class="bi bi-diagram-3 mr-0.5"></i>{{ task.subtask_count }}</span>
                                        </div>
                                        <div v-if="task.assignees.length" class="flex items-center gap-1 mt-1.5">
                                            <UserAvatar v-for="a in task.assignees.slice(0, 5)" :key="a.id" :src="a.avatar_url" :name="a.name" size="xs" />
                                            <span v-if="task.assignees.length > 5" class="text-[10px] text-slate-400 ml-1">+{{ task.assignees.length - 5 }}</span>
                                            <span v-if="task.due_date" class="text-[10px] text-slate-400 ml-2"><i class="bi bi-calendar3 mr-0.5"></i>{{ task.due_date }}</span>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-3 flex-shrink-0">
                                        <span class="text-xs px-2 py-0.5 rounded-full font-medium hidden sm:inline-flex" :class="statusClass(task.status)">{{ statusLabel(task.status) }}</span>
                                        <div v-if="task.estimated_hours && task.hours_logged > 0" class="hidden sm:block w-20">
                                            <div class="flex justify-between text-[10px] text-slate-400 mb-0.5">
                                                <span>{{ task.hours_logged }}h</span>
                                                <span>{{ task.burn_pct }}%</span>
                                            </div>
                                            <div class="h-1 bg-slate-100 dark:bg-slate-800 rounded-full overflow-hidden">
                                                <div class="h-1 rounded-full" :class="task.burn_pct > 100 ? 'bg-rose-500' : task.burn_pct > 80 ? 'bg-amber-500' : 'bg-emerald-500'" :style="'width:' + Math.min(100, task.burn_pct) + '%'"></div>
                                            </div>
                                        </div>
                                        <div v-else class="text-sm font-semibold text-slate-900 dark:text-white min-w-[36px] text-right">{{ task.hours_logged }}h</div>
                                    </div>
                                </div>
                            </div>
                            <div v-if="expandedTask === task.id" class="bg-slate-50 dark:bg-slate-800/40 px-5 py-3 border-t border-slate-100 dark:border-slate-800">
                                <p class="text-xs font-medium text-slate-500 uppercase tracking-wide mb-2">Hours by assignee</p>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <a v-for="a in task.assignees" :key="a.id" :href="a.progress_url" class="flex items-center gap-2.5 hover:bg-slate-100 dark:hover:bg-slate-700 rounded p-1 transition-colors">
                                        <UserAvatar :src="a.avatar_url" :name="a.name" size="sm" />
                                        <span class="text-sm text-slate-700 dark:text-slate-300 flex-1 min-w-0 truncate">{{ a.name }}</span>
                                        <span class="text-sm font-semibold text-slate-900 dark:text-white flex-shrink-0">{{ a.hours }}h</span>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div v-else class="px-5 py-10 text-center"><p class="text-sm text-slate-400">No tasks found for this project.</p></div>
                </div>
            </template>

            <!-- Members tab -->
            <template v-else-if="activeTab === 'members'">
                <div class="card overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-slate-100 dark:border-slate-800">
                        <h2 class="font-semibold text-slate-900 dark:text-white">Project Members</h2>
                    </div>
                    <div v-if="project.members?.length" class="divide-y divide-slate-50 dark:divide-slate-800/60">
                        <div v-for="m in project.members" :key="m.id" class="flex items-center gap-4 px-5 py-3.5">
                            <UserAvatar :src="m.avatar_url" :name="m.name" size="md" />
                            <div class="flex-1 min-w-0">
                                <p class="text-sm font-medium text-slate-900 dark:text-white">{{ m.name }}</p>
                                <p class="text-xs text-slate-500 capitalize">{{ m.role }}</p>
                            </div>
                            <div class="flex-shrink-0">
                                <a :href="m.progress_url" class="text-xs text-violet-600 dark:text-violet-400 hover:underline flex items-center gap-1">
                                    <i class="bi bi-graph-up"></i> View Progress
                                </a>
                            </div>
                        </div>
                    </div>
                    <div v-else class="px-5 py-10 text-center"><p class="text-sm text-slate-400">No members assigned to this project.</p></div>
                </div>
            </template>

            <!-- Overview tab -->
            <template v-else-if="activeTab === 'overview'">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="card p-5">
                        <h3 class="font-semibold text-sm text-slate-900 dark:text-white mb-3">Project Details</h3>
                        <dl class="space-y-2 text-sm">
                            <div class="flex justify-between"><dt class="text-slate-500">Status</dt><dd class="font-medium capitalize">{{ project.status?.replace('_', ' ') }}</dd></div>
                            <div class="flex justify-between" v-if="project.priority"><dt class="text-slate-500">Priority</dt><dd class="font-medium capitalize">{{ project.priority }}</dd></div>
                            <div class="flex justify-between" v-if="project.start_date"><dt class="text-slate-500">Start Date</dt><dd>{{ project.start_date }}</dd></div>
                            <div class="flex justify-between" v-if="project.due_date"><dt class="text-slate-500">Due Date</dt><dd :class="project.is_overdue ? 'text-rose-500 font-semibold' : ''">{{ project.due_date }}</dd></div>
                            <div class="flex justify-between" v-if="project.budget"><dt class="text-slate-500">Budget</dt><dd>${{ project.budget }}</dd></div>
                            <div class="flex justify-between" v-if="project.owner_name"><dt class="text-slate-500">Owner</dt><dd>{{ project.owner_name }}</dd></div>
                            <div class="flex justify-between" v-if="project.team_name"><dt class="text-slate-500">Team</dt><dd>{{ project.team_name }}</dd></div>
                        </dl>
                    </div>
                    <div class="card p-5">
                        <h3 class="font-semibold text-sm text-slate-900 dark:text-white mb-3">Task Breakdown</h3>
                        <dl class="space-y-2 text-sm">
                            <div class="flex justify-between"><dt class="text-slate-500">Total Tasks</dt><dd class="font-semibold">{{ summary.tasks_total }}</dd></div>
                            <div class="flex justify-between"><dt class="text-slate-500">Completed</dt><dd class="font-semibold text-emerald-600">{{ summary.tasks_done }}</dd></div>
                            <div class="flex justify-between"><dt class="text-slate-500">In Progress</dt><dd class="font-semibold text-blue-600">{{ summary.tasks_in_progress }}</dd></div>
                            <div class="flex justify-between"><dt class="text-slate-500">Todo</dt><dd>{{ summary.tasks_todo }}</dd></div>
                            <div class="flex justify-between" v-if="summary.overdue_tasks"><dt class="text-slate-500">Overdue</dt><dd class="font-semibold text-rose-600">{{ summary.overdue_tasks }}</dd></div>
                            <div class="flex justify-between"><dt class="text-slate-500">Subtasks</dt><dd>{{ summary.subtasks_total }}</dd></div>
                            <div class="flex justify-between"><dt class="text-slate-500">Hours Logged</dt><dd class="font-semibold">{{ summary.total_hours }}h</dd></div>
                            <div class="flex justify-between" v-if="summary.estimated_hours"><dt class="text-slate-500">Estimated</dt><dd>{{ summary.estimated_hours }}h</dd></div>
                        </dl>
                    </div>
                </div>
            </template>
        </div>
    </AppLayout>
</template>
