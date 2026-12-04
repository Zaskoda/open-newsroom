<script setup lang="ts">
/**
 * The box a Broadcast picture is drawn in. It measures itself and hands its children one unit, `--su`: 1% of the
 * box's height (less if the box is narrower than 3:2). BroadcastVisual sizes everything in that unit, so the same
 * picture is right over the anchor's shoulder, beside a presenter or full screen, with crisp text and no scaling
 * transform: a wider box gives the picture more room instead of letterboxing it.
 */
import { onBeforeUnmount, onMounted, ref } from 'vue';

const box = ref<HTMLDivElement | null>(null);
const su = ref(0);
let ro: ResizeObserver | null = null;
function fit() {
    const el = box.value;
    if (!el) return;
    const w = el.clientWidth;
    const h = el.clientHeight;
    if (w > 0 && h > 0) su.value = Math.min(h / 100, w / 150);
}
onMounted(() => { ro = new ResizeObserver(fit); if (box.value) ro.observe(box.value); fit(); });
onBeforeUnmount(() => ro?.disconnect());
</script>

<template>
    <div ref="box" class="stage" :style="su ? { '--su': `${su}px` } : undefined">
        <slot />
    </div>
</template>

<style scoped>
.stage { position: relative; width: 100%; height: 100%; overflow: hidden; --su: 0.565vh; }
</style>
