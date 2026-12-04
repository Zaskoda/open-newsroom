<script setup lang="ts">
/**
 * A linked image (never downloaded or stored by the newsroom) with its credit. Loaded straight from where it
 * lives, without telling that site which page asked (no-referrer); if the site refuses or the link is dead,
 * the whole thing quietly disappears instead of showing a broken picture.
 */
import { ref } from 'vue';
import type { StoryImage } from '@/types/ww';

withDefaults(defineProps<{ image: StoryImage | null | undefined; credit?: boolean; imgClass?: string }>(), { credit: true, imgClass: 'h-48 w-full' });
const failed = ref(false);
</script>

<template>
    <figure v-if="image && !failed" class="min-w-0">
        <img :src="image.url" :alt="image.alt ?? ''" referrerpolicy="no-referrer" loading="lazy" decoding="async"
            class="rounded-lg bg-surface object-cover" :class="imgClass" @error="failed = true" />
        <figcaption v-if="credit" class="mt-1 truncate text-xs text-ink-3">
            <a v-if="image.credit_url" :href="image.credit_url" target="_blank" rel="noreferrer" class="hover:text-ink-2">{{ image.kind === 'wikipedia' ? 'Photo' : 'Image' }}: {{ image.credit }}</a>
            <span v-else>{{ image.credit }}</span><span v-if="image.licence"> · {{ image.licence }}</span>
        </figcaption>
    </figure>
</template>
