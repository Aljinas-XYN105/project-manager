<script setup>
import { useFloating } from '@/Composables/useFloating'
import { ref, computed, nextTick } from 'vue'
import UserAvatar from '@/Components/UserAvatar.vue'

const props = defineProps({
    modelValue: { type: [String, Number], default: '' },
    options: { type: Array, default: () => [] }, // string[] or {value, label, avatar?}[]
    placeholder: { type: String, default: 'Select…' },
    clearable: { type: Boolean, default: false },
    clearLabel: { type: String, default: 'None' },
    size: { type: String, default: 'md' },
})

const emit = defineEmits(['update:modelValue'])

const open = ref(false)
const query = ref('')
const searchInput = ref(null)
const wrapper = ref(null)
const { panel, style: panelStyle } = useFloating(open, wrapper)

function optVal(o) { return typeof o === 'string' ? o : o.value }
function optLabel(o) { return typeof o === 'string' ? o : o.label }
function optAvatar(o) { return typeof o === 'string' ? null : (o.avatar ?? null) }

function valMatch(a, b) {
    if (a === null || a === undefined || a === '') return false
    return String(a) === String(b)
}

const selectedOption = computed(() =>
    props.options.find(o => valMatch(props.modelValue, optVal(o))) ?? null
)

const selectedLabel = computed(() =>
    selectedOption.value ? optLabel(selectedOption.value) : ''
)

const filtered = computed(() => {
    const q = query.value.toLowerCase().trim()
    if (!q) return props.options
    return props.options.filter(o => optLabel(o).toLowerCase().includes(q))
})

function openDropdown() {
    open.value = true
    query.value = ''
    nextTick(() => searchInput.value?.focus())
}

function closeDropdown() {
    open.value = false
    query.value = ''
}

function pick(val) {
    emit('update:modelValue', val)
    closeDropdown()
}

function handleBlur(e) {
    if (!wrapper.value?.contains(e.relatedTarget) && !panel.value?.contains(e.relatedTarget)) {
        setTimeout(closeDropdown, 100)
    }
}

function onKeydown(e) {
    if (e.key === 'Escape') closeDropdown()
}
</script>

<template>
    <div ref="wrapper" class="relative" @keydown="onKeydown">
        <button
            type="button"
            :class="[
                'form-input w-full text-left flex items-center justify-between gap-2 cursor-pointer',
                size === 'sm' ? 'py-1.5 text-sm' : ''
            ]"
            @click="open ? closeDropdown() : openDropdown()"
            @blur="handleBlur"
        >
            <span class="flex items-center gap-2 min-w-0 flex-1">
                <UserAvatar v-if="selectedOption && optAvatar(selectedOption)"
                            :src="optAvatar(selectedOption)"
                            :name="selectedLabel"
                            size="xs" />
                <span :class="selectedLabel ? 'text-slate-900 dark:text-white' : 'text-slate-400 dark:text-slate-500'"
                      class="truncate">
                    {{ selectedLabel || placeholder }}
                </span>
            </span>
            <i class="bi bi-chevron-down text-slate-400 text-xs flex-shrink-0 transition-transform"
               :class="open ? 'rotate-180' : ''"></i>
        </button>

        <Teleport to="body">
<div v-if="open" ref="panel" :style="panelStyle" @keydown="onKeydown"
             class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 shadow-lg"
        >
            <div class="relative border-b border-slate-100 dark:border-slate-700">
                <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                <input
                    ref="searchInput"
                    v-model="query"
                    type="text"
                    placeholder="Search…"
                    class="w-full pl-8 pr-3 py-2 text-sm bg-transparent outline-none text-slate-800 dark:text-slate-100 placeholder:text-slate-400"
                    @blur="handleBlur"
                />
            </div>

            <ul class="max-h-52 overflow-y-auto py-1">
                <li v-if="clearable">
                    <button
                        type="button"
                        class="w-full text-left px-3 py-2 text-sm transition-colors"
                        :class="!modelValue
                            ? 'bg-violet-50 dark:bg-violet-900/20 text-violet-700 dark:text-violet-300 font-medium'
                            : 'text-slate-500 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-700/50'"
                        @mousedown.prevent="pick('')"
                    >
                        {{ clearLabel }}
                    </button>
                </li>

                <li v-for="o in filtered" :key="optVal(o)">
                    <button
                        type="button"
                        class="w-full text-left px-3 py-2 text-sm transition-colors flex items-center gap-2"
                        :class="valMatch(modelValue, optVal(o))
                            ? 'bg-violet-50 dark:bg-violet-900/20 text-violet-700 dark:text-violet-300 font-medium'
                            : 'text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/50'"
                        @mousedown.prevent="pick(optVal(o))"
                    >
                        <UserAvatar v-if="optAvatar(o)" :src="optAvatar(o)" :name="optLabel(o)" size="xs" />
                        {{ optLabel(o) }}
                    </button>
                </li>

                <li v-if="filtered.length === 0" class="px-3 py-3 text-sm text-slate-400 dark:text-slate-500 text-center">
                    No results found
                </li>
            </ul>
        </div>
</Teleport>
    </div>
</template>
