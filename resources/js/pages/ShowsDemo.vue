<script setup lang="ts">
/**
 * The newer shows' pictures on made-up payloads (ShowsController::fixtures, the shapes in docs/SHOWS-BIBLE.md), each
 * drawn three ways: full screen, beside a presenter, and over the anchor's shoulder. Plus two made-up editions in the
 * real player. Only locally, or with ?demo=1: for building and checking, not a page of the site.
 * /shows/demo/{type} shows one type only.
 */
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLayout from '@/components/ww/AppLayout.vue';
import BroadcastStage from '@/components/ww/BroadcastStage.vue';
import BroadcastPicture from '@/components/ww/BroadcastVisual.vue';
import type { BroadcastVisual } from '@/types/ww';

const props = defineProps<{ type: string | null; tz: string; next: { name: string; at: string }; visuals: Record<string, BroadcastVisual[]>; plays: string[] }>();
const types = computed(() => (props.type && props.visuals[props.type] ? [props.type] : Object.keys(props.visuals)));
const q = typeof location !== 'undefined' && location.search.includes('demo=1') ? '?demo=1' : '';
// the three boxes a picture is drawn in on air (KioskBroadcast's panel sizes, roughly)
const SIZES = [['Full screen', 'w-[48rem] max-w-full aspect-video'], ['Beside a presenter', 'w-[26rem] aspect-[4/3]'], ['Over the shoulder', 'w-[20rem] aspect-[16/10]']] as const;
</script>

<template>
    <AppLayout title="Show pictures (demo)">
        <div class="mb-4 flex flex-wrap items-center gap-2 text-sm">
            <span class="text-ink-3">Pictures:</span>
            <Link v-for="t in Object.keys(visuals)" :key="t" :href="`/shows/demo/${t}${q}`" class="rounded border border-line px-2 py-0.5" :class="type === t ? 'border-series-1 text-ink' : 'text-ink-2'">{{ t }}</Link>
            <Link :href="`/shows/demo${q}`" class="text-ink-3">all</Link>
            <span class="ml-4 text-ink-3">In the player:</span>
            <a v-for="p in plays" :key="p" :href="`/shows/demo/play-${p}${q}`" class="text-series-1">▶ {{ p }}</a>
        </div>
        <section v-for="t in types" :key="t" class="mb-8">
            <h2 class="mb-2 text-lg font-semibold">{{ t }}</h2>
            <div v-for="(v, i) in visuals[t]" :key="i" class="mb-4">
                <pre class="mb-1 overflow-x-auto text-xs text-ink-3">{{ JSON.stringify(v) }}</pre>
                <div class="flex flex-wrap items-start gap-3">
                    <figure v-for="[label, box] in SIZES" :key="label" class="m-0">
                        <div class="overflow-hidden rounded-lg border border-line bg-[#0b1020]" :class="box">
                            <BroadcastStage><BroadcastPicture :visual="v" edition="evening" :next="next" :tz="tz" :index="i" :count="visuals[t].length" /></BroadcastStage>
                        </div>
                        <figcaption class="text-xs text-ink-3">{{ label }}</figcaption>
                    </figure>
                </div>
            </div>
        </section>
    </AppLayout>
</template>
