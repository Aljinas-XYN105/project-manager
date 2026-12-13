<script setup>
import { ref, computed } from 'vue'
import { router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import DatePicker from '@/Components/DatePicker.vue'

const props = defineProps({
    leave: Object,
    types: Array,
})

const form = ref({
    leave_type_id: props.leave.leave_type_id,
    start_date: props.leave.start_date,
    end_date: props.leave.end_date,
    is_half_day: props.leave.is_half_day,
    reason: props.leave.reason ?? '',
})

const submitting = ref(false)
const formErrors = ref({})

const sameDay = computed(() => form.value.start_date === form.value.end_date)

function submit() {
    submitting.value = true
    formErrors.value = {}
    router.put(props.leave.update_url, form.value, {
        onError: errs => { formErrors.value = errs; submitting.value = false },
        onFinish: () => { submitting.value = false },
    })
}
</script>

<template>
    <AppLayout title="Edit Leave Request">
        <div class="max-w-lg mx-auto px-4 py-8">
            <div class="flex items-center gap-3 mb-6">
                <a :href="leave.index_url" class="text-slate-400 hover:text-slate-600 transition-colors">
                    <i class="bi bi-arrow-left text-lg"></i>
                </a>
                <h1 class="text-xl font-bold text-slate-900 dark:text-white">Edit Leave Request</h1>
            </div>

            <div class="card p-6 space-y-5">
                <!-- Leave Type -->
                <div>
                    <label class="form-label">Leave Type *</label>
                    <select v-model="form.leave_type_id" class="input" :class="{'border-rose-400': formErrors.leave_type_id}">
                        <option value="" disabled>Select type</option>
                        <option v-for="t in types" :key="t.id" :value="t.id">{{ t.name }}</option>
                    </select>
                    <p v-if="formErrors.leave_type_id" class="form-error">{{ formErrors.leave_type_id }}</p>
                </div>

                <!-- Dates -->
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="form-label">Start Date *</label>
                        <DatePicker v-model="form.start_date" class="input" :class="{'border-rose-400': formErrors.start_date}" />
                        <p v-if="formErrors.start_date" class="form-error">{{ formErrors.start_date }}</p>
                    </div>
                    <div>
                        <label class="form-label">End Date *</label>
                        <DatePicker v-model="form.end_date" class="input" :class="{'border-rose-400': formErrors.end_date}" />
                        <p v-if="formErrors.end_date" class="form-error">{{ formErrors.end_date }}</p>
                    </div>
                </div>

                <!-- Half day -->
                <div v-if="sameDay" class="flex items-center gap-3">
                    <input id="half-day" type="checkbox" v-model="form.is_half_day" class="rounded" />
                    <label for="half-day" class="text-sm text-slate-700 dark:text-slate-300 cursor-pointer">Half day</label>
                </div>

                <!-- Reason -->
                <div>
                    <label class="form-label">Reason <span class="text-slate-400 font-normal">(optional)</span></label>
                    <textarea v-model="form.reason" rows="3" class="input" placeholder="Reason for leave..."></textarea>
                </div>

                <!-- Actions -->
                <div class="flex gap-3 pt-2">
                    <button @click="submit" :disabled="submitting" class="btn-primary flex-1">
                        <i v-if="submitting" class="bi bi-arrow-repeat animate-spin mr-1"></i>
                        {{ submitting ? 'Saving…' : 'Save Changes' }}
                    </button>
                    <a :href="leave.index_url" class="btn-secondary flex-1 text-center">Cancel</a>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
