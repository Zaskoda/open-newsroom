<script setup lang="ts">
/**
 * A drop-down list of our own (the voice and speaker pickers on the cast page). A native <select> can't colour its
 * options reliably, and when the page re-renders (the clock ticks every second) an open native list jumps back to the
 * selected option; this list's hover is plain CSS, so it stays where the mouse is.
 * Options can be grouped and marked as taken (amber, with who has them).
 */
import { nextTick, onBeforeUnmount, ref } from 'vue';

export interface PickOption { value: string; label: string; sub?: string; group?: string; taken?: string | null }
const props = defineProps<{ options: PickOption[]; value: string; placeholder?: string }>();
const emit = defineEmits<{ pick: [value: string] }>();

const open = ref(false);
const root = ref<HTMLElement | null>(null);
const list = ref<HTMLElement | null>(null);
const current = () => props.options.find((o) => o.value === props.value);

function toggle() {
    open.value = !open.value;
    if (open.value) {
        document.addEventListener('mousedown', outside);
        nextTick(() => list.value?.querySelector('[data-on="1"]')?.scrollIntoView({ block: 'center' }));
    } else {
        document.removeEventListener('mousedown', outside);
    }
}
function outside(e: MouseEvent) { if (root.value && !root.value.contains(e.target as Node)) close(); }
function close() { open.value = false; document.removeEventListener('mousedown', outside); }
function choose(o: PickOption) { close(); if (o.value !== props.value) emit('pick', o.value); }
onBeforeUnmount(() => document.removeEventListener('mousedown', outside));
const groupStart = (i: number) => props.options[i].group && (i === 0 || props.options[i - 1].group !== props.options[i].group);
</script>

<template>
    <div ref="root" class="relative" @keydown.esc="close">
        <button type="button" class="flex w-full items-center justify-between gap-2 rounded border border-line bg-surface px-2 py-1 text-left text-sm hover:border-ink-3" @click="toggle">
            <span class="truncate">{{ current()?.label ?? placeholder ?? '—' }}<span v-if="current()?.sub" class="text-ink-3"> · {{ current()!.sub }}</span></span>
            <span class="text-ink-3">▾</span>
        </button>
        <div v-if="open" ref="list" class="absolute z-50 mt-1 max-h-80 w-full overflow-auto rounded-lg border border-line bg-surface py-1 shadow-2xl">
            <template v-for="(o, i) in options" :key="o.value">
                <div v-if="groupStart(i)" class="sticky top-0 z-10 bg-surface px-2 pt-2 pb-1 text-[11px] font-semibold tracking-wider text-ink-3 uppercase">{{ o.group }}</div>
                <button type="button" :data-on="o.value === value ? 1 : 0" class="pick" :class="{ on: o.value === value, taken: o.taken }" @click="choose(o)">
                    <span class="truncate">{{ o.label }}<span v-if="o.sub" class="opacity-60"> · {{ o.sub }}</span></span>
                    <span v-if="o.taken" class="shrink-0 text-xs font-semibold">{{ o.taken }}</span>
                    <span v-else-if="o.value === value" class="shrink-0 text-xs">✓</span>
                </button>
            </template>
        </div>
    </div>
</template>

<style scoped>
@reference "../../../css/app.css";
.pick { @apply flex w-full items-center justify-between gap-2 px-2 py-1 text-left text-sm; }
.pick:hover { @apply bg-series-1/20; }
.pick.taken { background: rgb(232 163 61 / 0.16); color: #f0c27a; }
.pick.taken:hover { background: rgb(232 163 61 / 0.32); }
.pick.on { @apply bg-series-1/15 font-semibold; }
</style>
