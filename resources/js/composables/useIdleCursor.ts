import { onMounted, onUnmounted, ref } from 'vue';

/**
 * Kiosk screens: hide the mouse pointer only after it has been still for a few seconds,
 * so it is out of the way on a TV but there the moment you move it (to click a button).
 */
export function useIdleCursor(ms = 3000) {
    const idle = ref(false);
    let timer: ReturnType<typeof setTimeout>;
    const wake = () => {
        idle.value = false;
        clearTimeout(timer);
        timer = setTimeout(() => (idle.value = true), ms);
    };
    const events = ['mousemove', 'mousedown', 'touchstart', 'wheel'] as const;
    onMounted(() => {
        events.forEach((e) => window.addEventListener(e, wake, { passive: true }));
        wake();
    });
    onUnmounted(() => {
        clearTimeout(timer);
        events.forEach((e) => window.removeEventListener(e, wake));
    });

    return idle;
}
