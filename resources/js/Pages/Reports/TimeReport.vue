<script setup>
import { ref, computed } from 'vue'
import { router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import DatePicker from '@/Components/DatePicker.vue'
import SearchSelect from '@/Components/SearchSelect.vue'
import ProjectSelect from '@/Components/ProjectSelect.vue'

const props = defineProps({
    from:         String,
    to:           String,
    summary:      Object,
    by_project:   Array,
    by_user:      Array,
    hours_by_day: Object,
    entries:      Object,
    projects:     Array,
    users:        Array,
    filters:      Object,
    export_url:   String,
})

const form = ref({
    from:       props.filters?.from       || props.from,
    to:         props.filters?.to         || props.to,
    project_id: props.filters?.project_id || '',
    user_id:    props.filters?.user_id    || '',
})

function applyFilters() { router.get(route('reports.time'), { ...form.value }) }
function resetFilters()  { router.get(route('reports.time')) }
function exportExcel()   { window.location.href = route('reports.time') + '?' + new URLSearchParams({ ...form.value, export: '1' }) }

const chartDays = computed(() => {
    const entries = Object.entries(props.hours_by_day || {})
    if (!entries.length) return []
    const max = Math.max(...entries.map(([,v]) => v), 0.1)
    return entries.map(([date, hours]) => ({
        date, hours: parseFloat(hours),
        label: new Date(date + 'T00:00:00').toLocaleDateString('en-US', { month: 'short', day: 'numeric' }),
        pct: Math.round((hours / max) * 100),
    }))
})
</script>

<template>
    <AppLayout title="Time Report">
        <div class="space-y-6">
            <div class="page-header">
                <div>
                    <div class="flex items-center gap-1.5 text-xs text-slate-400 mb-1">
                        <a :href="route('reports.index')" class="hover:text-violet-600 transition-colors">Reports</a>
                        <i class="bi bi-chevron-right text-[10px]"></i>
                        <span>Time</span>
                    </div>
                    <h1 class="page-title">Time Report</h1>
                    <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">{{ from }} — {{ to }}</p>
                </div>
                <button @click="exportExcel" class="btn-secondary btn-sm">
                    <i class="bi bi-file-earmark-spreadsheet text-emerald-500"></i> Export Excel
                </button>
            </div>

            <!-- Filters -->
            <div class="card p-4">
                <form @submit.prevent="applyFilters" class="flex flex-wrap gap-3 items-end">
                    <div><label class="form-label">From</label><DatePicker v-model="form.from" /></div>
                    <div><label class="form-label">To</label><DatePicker v-model="form.to" /></div>
                    <div>
                        <label class="form-label">Project</label>
                        <ProjectSelect v-model="form.project_id" :projects="projects" placeholder="All Projects" :clearable="true" />
                    </div>
                    <div>
                        <label class="form-label">User</label>
                        <SearchSelect v-model="form.user_id" :options="users.map(u => ({value: u.id, label: u.name}))" :clearable="true" clearLabel="All Users" placeholder="All Users" />
                    </div>
                    <button type="submit" class="btn-primary">Apply Filters</button>
                    <button type="button" @click="resetFilters" class="btn-secondary">Reset</button>
                </form>
            </div>

            <!-- Summary Cards -->
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4">
                <div class="stat-card">
                    <span class="text-sm text-slate-500 dark:text-slate-400">Total Hours</span>
                    <div class="text-3xl font-bold text-slate-900 dark:text-white">{{ summary.total_hours }}h</div>
                </div>
                <div class="stat-card">
                    <span class="text-sm text-slate-500 dark:text-slate-400">Billable</span>
                    <div class="text-3xl font-bold text-emerald-600 dark:text-emerald-400">{{ summary.billable_hours }}h</div>
                    <p class="text-xs text-slate-500">{{ summary.total_hours > 0 ? Math.round(summary.billable_hours / summary.total_hours * 100) : 0 }}% of total</p>
                </div>
                <div class="stat-card">
                    <span class="text-sm text-slate-500 dark:text-slate-400">Non-billable</span>
                    <div class="text-3xl font-bold text-slate-500 dark:text-slate-400">{{ summary.non_billable_hours }}h</div>
                </div>
                <div class="stat-card">
                    <span class="text-sm text-slate-500 dark:text-slate-400">Avg / Day</span>
                    <div class="text-3xl font-bold text-violet-600 dark:text-violet-400">{{ summary.avg_per_day }}h</div>
                </div>
                <div class="stat-card">
                    <span class="text-sm text-slate-500 dark:text-slate-400">Entries</span>
                    <div class="text-3xl font-bold text-slate-900 dark:text-white">{{ summary.entry_count }}</div>
                </div>
                <div class="stat-card">
                    <span class="text-sm text-slate-500 dark:text-slate-400">Members</span>
                    <div class="text-3xl font-bold text-slate-900 dark:text-white">{{ summary.active_members }}</div>
                    <p class="text-xs text-slate-500">logged time</p>
                </div>
            </div>

            <!-- Hours by day chart -->
            <div v-if="chartDays.length" class="card p-5">
                <h2 class="font-semibold text-slate-900 dark:text-white mb-4">Hours by Day</h2>
                <div class="flex items-end gap-1.5 overflow-x-auto pb-2" style="min-height:80px">
                    <div v-for="day in chartDays" :key="day.date" class="flex flex-col items-center gap-1 flex-shrink-0" style="min-width:32px">
                        <span class="text-[10px] text-slate-500">{{ day.hours }}h</span>
                        <div class="w-full rounded-t-sm bg-violet-500 dark:bg-violet-600 transition-all" :style="'height:' + Math.max(4, day.pct * 0.6) + 'px'"></div>
                        <span class="text-[9px] text-slate-400 rotate-45 origin-left mt-1 whitespace-nowrap">{{ day.label }}</span>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- By Project -->
                <div v-if="by_project?.length" class="card">
                    <div class="p-5 border-b border-slate-200 dark:border-slate-700">
                        <h2 class="font-semibold text-slate-900 dark:text-white">Hours by Project</h2>
                    </div>
                    <div class="divide-y divide-slate-100 dark:divide-slate-700">
                        <div v-for="row in by_project" :key="row.name" class="p-4 flex items-center gap-4">
                            <div class="w-3 h-3 rounded-full flex-shrink-0" :style="'background:' + row.color"></div>
                            <div class="flex-1 min-w-0">
                                <p class="text-sm font-medium text-slate-900 dark:text-white truncate">{{ row.name }}</p>
                                <div class="h-1.5 bg-slate-100 dark:bg-slate-800 rounded-full mt-1.5">
                                    <div class="h-1.5 rounded-full" :style="'width:' + row.pct + '%; background:' + row.color"></div>
                                </div>
                            </div>
                            <div class="text-right flex-shrink-0">
                                <p class="text-sm font-semibold text-slate-900 dark:text-white">{{ row.hours }}h</p>
                                <p class="text-xs text-slate-500">{{ row.pct }}%</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- By User -->
                <div v-if="by_user?.length" class="card">
                    <div class="p-5 border-b border-slate-200 dark:border-slate-700">
                        <h2 class="font-semibold text-slate-900 dark:text-white">Hours by Member</h2>
                    </div>
                    <div class="divide-y divide-slate-100 dark:divide-slate-700">
                        <div v-for="row in by_user" :key="row.name" class="p-4 flex items-center gap-3">
                            <img :src="row.avatar_url" class="w-7 h-7 rounded-full object-cover flex-shrink-0" :alt="row.name" />
                            <div class="flex-1 min-w-0">
                                <a :href="row.progress_url" class="text-sm font-medium text-slate-900 dark:text-white hover:text-violet-600 dark:hover:text-violet-400 transition-colors truncate block">{{ row.name }}</a>
                                <div class="h-1.5 bg-slate-100 dark:bg-slate-800 rounded-full mt-1.5">
                                    <div class="h-1.5 rounded-full bg-violet-500" :style="'width:' + row.pct + '%'"></div>
                                </div>
                            </div>
                            <div class="text-right flex-shrink-0">
                                <p class="text-sm font-semibold text-slate-900 dark:text-white">{{ row.hours }}h</p>
                                <p class="text-xs text-slate-500">{{ row.entry_count }} entries</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Detailed Entries -->
            <div class="card">
                <div class="p-5 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between">
                    <h2 class="font-semibold text-slate-900 dark:text-white">Detailed Entries</h2>
                    <span class="text-sm text-slate-500">{{ entries.total }} entries</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 dark:border-slate-700 text-left bg-slate-50 dark:bg-slate-800/50">
                                <th class="px-5 py-3 font-medium text-xs text-slate-500 uppercase tracking-wide">Date</th>
                                <th class="px-5 py-3 font-medium text-xs text-slate-500 uppercase tracking-wide">User</th>
                                <th class="px-5 py-3 font-medium text-xs text-slate-500 uppercase tracking-wide">Project / Task</th>
                                <th class="px-5 py-3 font-medium text-xs text-slate-500 uppercase tracking-wide">Time</th>
                                <th class="px-5 py-3 font-medium text-xs text-slate-500 uppercase tracking-wide">Duration</th>
                                <th class="px-5 py-3 font-medium text-xs text-slate-500 uppercase tracking-wide">Billable</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                            <template v-if="entries.data?.length">
                                <tr v-for="entry in entries.data" :key="entry.id" class="hover:bg-slate-50 dark:hover:bg-slate-700/30">
                                    <td class="px-5 py-3 text-slate-700 dark:text-slate-300 whitespace-nowrap">{{ entry.date }}</td>
                                    <td class="px-5 py-3">
                                        <div class="flex items-center gap-2">
                                            <img :src="entry.user_avatar" class="w-6 h-6 rounded-full object-cover" alt="">
                                            <span class="text-slate-700 dark:text-slate-300">{{ entry.user_name }}</span>
                                        </div>
                                    </td>
                                    <td class="px-5 py-3">
                                        <div class="flex items-center gap-2">
                                            <div class="w-2 h-2 rounded-full flex-shrink-0" :style="'background:' + entry.project_color"></div>
                                            <div>
                                                <p class="font-medium text-slate-900 dark:text-white">{{ entry.project }}</p>
                                                <p class="text-xs text-slate-500">{{ entry.task }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-5 py-3 text-xs text-slate-500 font-mono whitespace-nowrap">{{ entry.started_at }} – {{ entry.stopped_at }}</td>
                                    <td class="px-5 py-3 font-mono font-semibold text-slate-900 dark:text-white">{{ entry.duration }}</td>
                                    <td class="px-5 py-3">
                                        <span v-if="entry.is_billable" class="badge bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400">Billable</span>
                                        <span v-else class="badge bg-slate-100 text-slate-500">Non-billable</span>
                                    </td>
                                </tr>
                            </template>
                            <tr v-else>
                                <td colspan="6" class="px-5 py-10 text-center text-slate-400">No time entries for this period.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-if="entries.last_page > 1" class="p-4 border-t border-slate-200 dark:border-slate-700 flex gap-2 flex-wrap">
                    <template v-for="link in entries.links" :key="link.label">
                        <span v-if="!link.url" class="px-2 py-1 text-sm text-slate-300 dark:text-slate-600" v-html="link.label"></span>
                        <button v-else @click="router.get(link.url)" class="px-2 py-1 text-sm rounded"
                                :class="link.active ? 'bg-violet-600 text-white' : 'text-slate-600 hover:bg-slate-100 dark:hover:bg-slate-800'"
                                v-html="link.label"></button>
                    </template>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
