<script setup>
import { ref } from 'vue'
import { router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import DatePicker from '@/Components/DatePicker.vue'

const props = defineProps({
    expense: Object,
    categories: Array,
})

const form = ref({
    title: props.expense.title,
    amount: props.expense.amount,
    currency: props.expense.currency,
    category: props.expense.category,
    expense_date: props.expense.expense_date,
    description: props.expense.description ?? '',
})

const files = ref([])
const fileErrors = ref([])
const submitting = ref(false)
const formErrors = ref({})

function categoryIcon(cat) {
    return { Travel: 'bi-airplane', Meals: 'bi-cup-hot', 'Office Supplies': 'bi-pencil-square', Software: 'bi-laptop', Training: 'bi-mortarboard', Accommodation: 'bi-building' }[cat] ?? 'bi-receipt'
}

function addFiles(fileList) {
    fileErrors.value = []
    const allowed = ['jpg', 'jpeg', 'png', 'pdf', 'webp']
    const maxBytes = 5 * 1024 * 1024
    for (const f of fileList) {
        const ext = f.name.split('.').pop().toLowerCase()
        if (!allowed.includes(ext)) { fileErrors.value.push(f.name + ': unsupported type'); continue }
        if (f.size > maxBytes) { fileErrors.value.push(f.name + ': exceeds 5 MB'); continue }
        files.value.push({ file: f, name: f.name })
    }
}

function removeFile(idx) { files.value.splice(idx, 1) }

function submit() {
    submitting.value = true
    formErrors.value = {}
    const fd = new FormData()
    fd.append('_method', 'PUT')
    Object.entries(form.value).forEach(([k, v]) => v != null && fd.append(k, v))
    files.value.forEach(f => fd.append('receipts[]', f.file))

    router.post(props.expense.update_url, fd, {
        forceFormData: true,
        onError: errs => { formErrors.value = errs; submitting.value = false },
        onSuccess: () => { submitting.value = false },
        onFinish: () => { submitting.value = false },
    })
}
</script>

<template>
    <AppLayout title="Edit Expense">
        <div class="max-w-2xl mx-auto px-4 py-8">
            <div class="flex items-center gap-3 mb-6">
                <a :href="expense.index_url" class="text-slate-400 hover:text-slate-600 transition-colors">
                    <i class="bi bi-arrow-left text-lg"></i>
                </a>
                <h1 class="text-xl font-bold text-slate-900 dark:text-white">Edit Expense</h1>
            </div>

            <div class="card p-6 space-y-5">
                <!-- Title -->
                <div>
                    <label class="form-label">Title *</label>
                    <input v-model="form.title" type="text" class="form-input" :class="{'border-rose-400': formErrors.title}" placeholder="e.g. Flight to Mumbai" />
                    <p v-if="formErrors.title" class="form-error">{{ formErrors.title }}</p>
                </div>

                <!-- Amount + Currency -->
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="form-label">Amount *</label>
                        <input v-model="form.amount" type="number" step="0.01" min="0.01" class="form-input" :class="{'border-rose-400': formErrors.amount}" />
                        <p v-if="formErrors.amount" class="form-error">{{ formErrors.amount }}</p>
                    </div>
                    <div>
                        <label class="form-label">Currency</label>
                        <input v-model="form.currency" type="text" maxlength="3" class="form-input" placeholder="INR" />
                    </div>
                </div>

                <!-- Category -->
                <div>
                    <label class="form-label">Category *</label>
                    <div class="grid grid-cols-3 gap-2">
                        <button v-for="cat in categories" :key="cat" type="button"
                                @click="form.category = cat"
                                class="flex flex-col items-center gap-1 p-3 rounded-xl border text-sm transition-all"
                                :class="form.category === cat
                                    ? 'border-violet-500 bg-violet-50 dark:bg-violet-900/20 text-violet-700 dark:text-violet-300'
                                    : 'border-slate-200 dark:border-slate-700 text-slate-500 hover:border-violet-300'">
                            <i :class="'bi ' + categoryIcon(cat) + ' text-lg'"></i>
                            <span>{{ cat }}</span>
                        </button>
                    </div>
                    <p v-if="formErrors.category" class="form-error mt-1">{{ formErrors.category }}</p>
                </div>

                <!-- Date -->
                <div>
                    <label class="form-label">Expense Date *</label>
                    <DatePicker v-model="form.expense_date" />
                    <p v-if="formErrors.expense_date" class="form-error">{{ formErrors.expense_date }}</p>
                </div>

                <!-- Description -->
                <div>
                    <label class="form-label">Description</label>
                    <textarea v-model="form.description" rows="3" class="form-input" placeholder="Additional details..."></textarea>
                </div>

                <!-- Existing receipts -->
                <div v-if="expense.receipts?.length">
                    <label class="form-label">Existing Receipts</label>
                    <div class="flex flex-wrap gap-2">
                        <a v-for="r in expense.receipts" :key="r.url" :href="r.url" target="_blank"
                           class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-sm text-slate-600 dark:text-slate-300 hover:bg-slate-200 transition-colors">
                            <i class="bi bi-paperclip text-xs"></i>
                            {{ r.name }}
                        </a>
                    </div>
                </div>

                <!-- Add new receipts -->
                <div>
                    <label class="form-label">Add More Receipts</label>
                    <label class="flex items-center gap-2 cursor-pointer border border-dashed border-slate-300 dark:border-slate-700 rounded-xl p-4 hover:border-violet-400 transition-colors">
                        <i class="bi bi-upload text-slate-400"></i>
                        <span class="text-sm text-slate-500">Click to upload (JPG, PNG, PDF, WEBP · max 5MB each)</span>
                        <input type="file" multiple accept=".jpg,.jpeg,.png,.pdf,.webp" class="hidden"
                               @change="addFiles($event.target.files)" />
                    </label>
                    <p v-if="formErrors.receipts" class="form-error mt-1">{{ formErrors.receipts }}</p>
                    <p v-for="err in fileErrors" :key="err" class="form-error mt-1">{{ err }}</p>
                    <div v-if="files.length" class="mt-2 flex flex-wrap gap-2">
                        <span v-for="(f, i) in files" :key="i"
                              class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-violet-50 dark:bg-violet-900/20 text-violet-700 dark:text-violet-300 text-xs">
                            {{ f.name }}
                            <button type="button" @click="removeFile(i)" class="ml-1 text-violet-400 hover:text-rose-500">
                                <i class="bi bi-x"></i>
                            </button>
                        </span>
                    </div>
                </div>

                <!-- Actions -->
                <div class="flex gap-3 pt-2">
                    <button @click="submit" :disabled="submitting" class="btn-primary flex-1">
                        <i v-if="submitting" class="bi bi-arrow-repeat animate-spin mr-1"></i>
                        {{ submitting ? 'Saving…' : 'Save Changes' }}
                    </button>
                    <a :href="expense.index_url" class="btn-secondary flex-1 text-center">Cancel</a>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
