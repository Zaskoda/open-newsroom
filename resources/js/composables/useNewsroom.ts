import { usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

/**
 * The wordmark's two halves (the second in the accent colour): "Open Newsroom" → ["Open ", "Newsroom"],
 * "NewsRoom" → ["News", "Room"], one plain word → [word, ""].
 */
export function wordParts(name: string): [string, string] {
    const sp = name.indexOf(' ');
    if (sp > 0) {
        return [name.slice(0, sp + 1), name.slice(sp + 1)];
    }

    const m = name.match(/^([A-Z][a-z0-9]+)([A-Z].*)$/);

    return m ? [m[1], m[2]] : [name, ''];
}

/** A name that wins over the newsroom's while it is set: a special that carries its own brand (KioskBroadcast). */
export const brandOverride = ref<string | null>(null);

/** The newsroom's name (the pack's, config newsroom.name), shared with every page, and its wordmark halves. */
export function useNewsroom() {
    const page = usePage();
    const name = computed(() => brandOverride.value ?? (page.props.name as string | undefined) ?? 'Open Newsroom');

    const home = computed(() => ({ name: 'home', local: 'home', region: '', slide: 'Local', tz: 'UTC', ...((page.props.homeNames as object | undefined) ?? {}) }) as
        { name: string; local: string; region: string; slide: string; tz: string });

    return { name, mark: computed(() => wordParts(name.value)), home };
}
