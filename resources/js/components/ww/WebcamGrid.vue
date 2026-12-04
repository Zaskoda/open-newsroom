<script setup lang="ts">
/**
 * Live road/traffic camera snapshots. They are plain JPEGs on the providers' servers;
 * we reload them every `refresh` seconds with a cache-busting parameter.
 */
import { onMounted, onUnmounted, ref } from 'vue';
import type { Webcam } from '@/types/ww';

const props = withDefaults(defineProps<{ cams: (Webcam & { place?: string })[]; refresh?: number; cols?: string; big?: boolean }>(),
    { refresh: 60, cols: 'sm:grid-cols-2 lg:grid-cols-3' });
const tick = ref(Date.now());
const failed = ref<Record<string, boolean>>({});
let id: ReturnType<typeof setInterval>;
onMounted(() => (id = setInterval(() => (tick.value = Date.now()), props.refresh * 1000)));
onUnmounted(() => clearInterval(id));
const src = (url: string) => `${url}${url.includes('?') ? '&' : '?'}t=${Math.floor(tick.value / 1000)}`;
</script>

<template>
    <div v-if="cams.length" class="grid gap-3" :class="cols">
        <figure v-for="c in cams" :key="c.image" class="overflow-hidden rounded-lg border border-line bg-surface">
            <a :href="c.image" target="_blank" class="block aspect-video bg-black">
                <img v-if="!failed[c.image]" :src="src(c.image)" :alt="c.name" class="h-full w-full object-cover" loading="lazy"
                    referrerpolicy="no-referrer" @error="failed[c.image] = true" @load="failed[c.image] = false" />
                <div v-else class="flex h-full items-center justify-center text-xs text-ink-3">camera unavailable</div>
            </a>
            <figcaption class="truncate px-2 py-1 text-ink-2" :class="big ? 'text-lg' : 'text-xs'">
                <span v-if="c.place" class="text-ink">{{ c.place }} · </span>{{ c.name }}
            </figcaption>
        </figure>
    </div>
    <div v-else class="text-sm text-ink-3">No public cameras found near here yet.</div>
</template>
