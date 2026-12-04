import { onBeforeUnmount, onMounted, ref } from 'vue';
import type { Ref } from 'vue';

/** Track an element's width, so SVG charts draw at real pixel size (crisp text, no stretching). */
export function useWidth(el: Ref<HTMLElement | undefined>, fallback = 600) {
    const width = ref(fallback);
    let ro: ResizeObserver | null = null;
    onMounted(() => {
        ro = new ResizeObserver(([e]) => (width.value = Math.max(200, Math.floor(e.contentRect.width))));
        if (el.value) ro.observe(el.value);
    });
    onBeforeUnmount(() => ro?.disconnect());
    return width;
}
