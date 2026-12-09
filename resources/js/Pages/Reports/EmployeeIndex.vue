<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import UserAvatar from '@/Components/UserAvatar.vue'

defineProps({
    users: Array,
})
</script>

<template>
    <AppLayout title="Employee Progress">
        <div class="space-y-6">
            <div class="page-header">
                <div>
                    <div class="flex items-center gap-1.5 text-xs text-slate-400 mb-1">
                        <a :href="route('reports.index')" class="hover:text-violet-600 transition-colors">Reports</a>
                        <i class="bi bi-chevron-right text-[10px]"></i>
                        <span>Employee Progress</span>
                    </div>
                    <h1 class="page-title">Employee Progress</h1>
                    <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Select an employee to view their detailed progress report.</p>
                </div>
            </div>

            <div class="card">
                <div class="p-5 border-b border-slate-100 dark:border-slate-800">
                    <h2 class="font-semibold text-slate-900 dark:text-white">Active Employees</h2>
                </div>
                <div class="divide-y divide-slate-50 dark:divide-slate-800/60">
                    <a v-for="user in users" :key="user.id"
                       :href="user.show_url"
                       class="flex items-center gap-4 px-5 py-3.5 hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors group">
                        <UserAvatar :src="user.avatar_url" :name="user.name" size="lg" />
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-semibold text-slate-900 dark:text-white group-hover:text-violet-600 dark:group-hover:text-violet-400 transition-colors">{{ user.name }}</p>
                            <p v-if="user.job_title" class="text-xs text-slate-500 mt-0.5">{{ user.job_title }}</p>
                        </div>
                        <i class="bi bi-chevron-right text-slate-400 text-sm"></i>
                    </a>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
