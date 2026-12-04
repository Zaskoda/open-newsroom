<script setup lang="ts">
/**
 * Fit text into its box for the TV kiosk: start at `max` px and step the font down
 * until the content fits, but never below `min`. If it still overflows at `min`,
 * show what fits and fade the bottom edge instead of running off the screen.
 * Children should size themselves in `em` so they scale with it.
 */
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = withDefaults(defineProps<{ max?: number; min?: number; watchKey?: unknown }>(), { max: 44, min: 26 });
const el = ref<HTMLDivElement>();
const size = ref(props.max);
const overflow = ref(false);
let ro: ResizeObserver | null = null;

async function fit() {
    if (!el.value) return;
    size.value = props.max;
    await nextTick();
    while (el.value.scrollHeight > el.value.clientHeight + 1 && size.value > props.min) {
        size.value -= 2;
        await nextTick();
    }
    overflow.value = el.value.scrollHeight > el.value.clientHeight + 1;
}
onMounted(() => {
    fit();
    ro = new ResizeObserver(() => fit());
    ro.observe(el.value!);
});
onBeforeUnmount(() => ro?.disconnect());
watch(() => props.watchKey, () => fit());
</script>

<template>
    <div ref="el" class="h-full overflow-hidden" :class="{ 'fit-fade': overflow }" :style="{ fontSize: `${size}px`, lineHeight: 1.3 }">
        <slot />
    </div>
</template>

<style scoped>
.fit-fade { mask-image: linear-gradient(to bottom, black 85%, transparent 100%); }
</style>
