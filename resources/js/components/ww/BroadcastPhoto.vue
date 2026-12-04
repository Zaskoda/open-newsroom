<script setup lang="ts">
/**
 * A story's photo, filling the Broadcast panel it is in. Like StoryImage it is only linked (never stored), loaded
 * without a referrer, and credited; unlike it, it fills its box: a landscape photo is cropped to cover, anything
 * else (a portrait, a flag, a logo) is shown whole over a blurred copy of itself, so no photo is ever stretched or
 * left floating in an empty panel. If the link is dead it says so ('failed') and draws nothing.
 */
import { ref, watch } from 'vue';
import type { StoryImage } from '@/types/ww';

const props = withDefaults(defineProps<{ image: StoryImage | null | undefined; whole?: boolean; drift?: boolean; credit?: boolean }>(),
    { whole: false, drift: false, credit: true });
const emit = defineEmits<{ failed: [] }>();
const failed = ref(false);
const contain = ref(props.whole);
watch(() => props.image?.url, () => { failed.value = false; contain.value = props.whole; });
function loaded(e: Event) {
    const img = e.target as HTMLImageElement;
    const ratio = img.naturalWidth / Math.max(1, img.naturalHeight);
    contain.value = props.whole || ratio < 1.25 || img.naturalWidth < 480;
}
function broke() { failed.value = true; emit('failed'); }
</script>

<template>
    <figure v-if="image && !failed" class="photo">
        <img v-if="contain" :src="image.url" alt="" aria-hidden="true" referrerpolicy="no-referrer" decoding="async" class="back" />
        <img :src="image.url" :alt="image.alt ?? ''" referrerpolicy="no-referrer" decoding="async" class="main"
            :class="[contain ? 'whole' : 'cover', { drift: drift && !contain }]" @load="loaded" @error="broke" />
        <figcaption v-if="credit && image.credit" class="credit">{{ image.kind === 'wikipedia' ? 'Photo' : 'Image' }}: {{ image.credit }}<span v-if="image.licence"> · {{ image.licence }}</span></figcaption>
    </figure>
</template>

<style scoped>
.photo { position: absolute; inset: 0; margin: 0; overflow: hidden; background: #070a14; }
.back { position: absolute; inset: -8%; width: 116%; height: 116%; object-fit: cover; filter: blur(calc(var(--su, 0.565vh) * 5)) brightness(0.45) saturate(1.1); }
.main { position: absolute; inset: 0; width: 100%; height: 100%; }
.cover { object-fit: cover; object-position: 50% 32%; }
.whole { object-fit: contain; padding: calc(var(--su, 0.565vh) * 9); filter: drop-shadow(0 calc(var(--su, 0.565vh) * 1.5) calc(var(--su, 0.565vh) * 4) rgba(0, 0, 0, 0.55)); }
.drift { animation: drift 30s ease-out both; }
@keyframes drift { from { transform: scale(1); } to { transform: scale(1.08); } }
.credit { position: absolute; right: calc(var(--su, 0.565vh) * 2.4); top: calc(var(--su, 0.565vh) * 2.4); max-width: 60%; padding: calc(var(--su, 0.565vh) * 0.5) calc(var(--su, 0.565vh) * 1.6);
    border-radius: 99px; background: rgba(4, 6, 14, 0.62); color: rgba(255, 255, 255, 0.82); font-size: max(calc(var(--su, 0.565vh) * 2.9), 10px); line-height: 1.3;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
@media (prefers-reduced-motion: reduce) { .drift { animation: none; } }
</style>
