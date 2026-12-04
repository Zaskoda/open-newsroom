import { onMounted, onUnmounted, ref } from 'vue';

/** A Date that updates every `ms` (default 1s) — for clocks and countdowns. */
export function useNow(ms = 1000) {
    const now = ref(new Date());
    let id: ReturnType<typeof setInterval>;
    onMounted(() => (id = setInterval(() => (now.value = new Date()), ms)));
    onUnmounted(() => clearInterval(id));
    return now;
}
