<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{ title: string; href?: string; note?: string }>();
</script>

<template>
    <section class="flex min-w-0 flex-col rounded-xl border border-line bg-panel">
        <header class="flex items-baseline gap-3 px-4 pt-3 pb-2">
            <h2 class="text-xs font-semibold tracking-widest text-ink-2 uppercase">{{ title }}</h2>
            <span v-if="note" class="text-xs text-ink-3">{{ note }}</span>
            <slot name="actions" />
            <Link v-if="href" :href="href" class="ml-auto text-xs text-ink-3 hover:text-ink">more →</Link>
        </header>
        <div class="min-h-0 flex-1 px-4 pb-4"><slot /></div>
    </section>
</template>
