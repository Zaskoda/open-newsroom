<script setup lang="ts">
/**
 * Site frame: the sections (Today, Stories, Shows, Places, Earth, Systems, Interests, Ask, Studio, System), each with
 * its own tabs, the Screens menu, and a search box (docs/NAVIGATION.md).
 *
 * Pages are for browsing; screens are for leaving on (full screen, no menu, they start by themselves and loop): the
 * screens live only in the Screens menu and open in a new tab. Studio is how it looks and sounds; System is how it runs.
 * A section lights up when the path starts with one of its `match` entries; the first section that matches wins, so
 * Studio (which owns /admin/backdrops) comes before System (which owns the rest of /admin).
 */
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useNow } from '@/composables/useNow';
import { clock } from '@/lib/format';

import { useNewsroom, wordParts } from '@/composables/useNewsroom';
defineProps<{ title?: string }>();
const now = useNow();
const page = usePage();
// the pack's extra links (config newsroom.links): [label, url] in the menus, [label, url, about] among the screens
const menuLinks = (page.props.menuLinks ?? {}) as { studio?: [string, string][]; system?: [string, string][]; screens?: [string, string, string?][] };

interface Section { label: string; href: string; match: string[]; tabs: [string, string][]; links?: [string, string][] }
// the Shows tabs come from the registry (config/shows.php and its recordings, shared by HandleInertiaRequests), never hard-coded
const shows = computed(() => (page.props as unknown as { showTabs?: { key: string; short: string }[] }).showTabs ?? []);
const sections = computed<Section[]>(() => [
    { label: 'Today', href: '/', match: ['/', '/briefing', '/daily', '/reports', '/search', '/watches'],
        tabs: [['Today', '/'], ['Watches', '/watches'], ['Briefing', '/briefing'], ['Daily summary', '/daily'], ['10-minute checks', '/reports']] },
    { label: 'Stories', href: '/stories', match: ['/stories', '/pulse', '/claims'], tabs: [['Stories', '/stories'], ['Trending', '/pulse'], ['Claims', '/claims']] },
    { label: 'Shows', href: '/shows', match: ['/shows'], tabs: shows.value.map((x) => [x.short, `/shows?show=${x.key}`] as [string, string]) },
    { label: 'Places', href: '/locations', match: ['/locations', '/here', '/map'], tabs: [['All places', '/locations'], ['Map', '/map'], ['Where are you?', '/here']] },
    { label: 'Earth', href: '/hazards', match: ['/hazards', '/space', '/sea', '/air', '/planet'],
        tabs: [['Hazards', '/hazards'], ['Sea', '/sea'], ['Air', '/air'], ['Sky and radio', '/space'], ['Planet vitals', '/planet']] },
    { label: 'Systems', href: '/cyber', match: ['/cyber', '/markets', '/supply', '/travel', '/grid', '/mesh'],
        tabs: [['Internet and cyber', '/cyber'], ['Markets', '/markets'], ['Supply chain', '/supply'], ['Travel', '/travel'], ['Mesh', '/mesh']] },
    { label: 'Interests', href: '/interests', match: ['/interests'], tabs: [] },
    { label: 'Ask', href: '/ask', match: ['/ask'], tabs: [] },
    // how it looks and sounds (the narration and broadcast settings are still cards on Admin: linked, not moved)
    { label: 'Studio', href: '/cast', match: ['/studio', '/cast', '/admin/backdrops'],
        tabs: [['Cast', '/cast'], ['Faces', '/studio/faces'], ['Voices', '/studio/voices'], ['Backdrops', '/admin/backdrops'], ['Narration and broadcast settings', '/admin#narration']],
        links: menuLinks.studio ?? [] },
    // how it runs
    { label: 'System', href: '/admin', match: ['/admin', '/review', '/status', '/monitor'], tabs: [['Admin', '/admin'], ['Review', '/review'], ['Monitor', '/monitor'], ['Sources', '/status']],
        links: menuLinks.system ?? [] },
]);
const current = computed(() => page.url.split('?')[0]);
const hit = (href: string) => (href === '/' ? current.value === '/' : current.value === href || current.value.startsWith(href + '/'));
const section = computed(() => sections.value.find((s) => s.match.some(hit)) ?? sections.value[0]);
// a tab with a query (/shows?show=news) is lit by its whole address (the bare /shows is its section's first tab); a
// tab with a #card (a link into another page) is never lit
const tabHit = (href: string) => {
    if (href.includes('#')) return false;
    if (!href.includes('?')) return hit(href);
    const path = page.url.split('&page=')[0];
    return path === href || (page.url === href.split('?')[0] && section.value.tabs[0]?.[1] === href);
};
const q = ref(new URLSearchParams(page.url.split('?')[1] ?? '').get('q') ?? '');
const search = () => q.value.trim() && router.get('/search', { q: q.value.trim() });
const kioskOpen = ref(false);
let closeTimer: ReturnType<typeof setTimeout> | undefined;
const keepOpen = () => clearTimeout(closeTimer);
const closeSoon = () => { closeTimer = setTimeout(() => (kioskOpen.value = false), 350); };   // a little grace for wobbly pointers
// Screens: full screen, no menu, they start by themselves and loop. To choose what to watch, use Shows.
const kiosks = [
    { label: 'Live dashboard', href: '/kiosk', about: 'Full screen, runs by itself: what changed, places, weather, markets, sky, with narration' },
    { label: 'Stream', href: '/kiosk/log', about: 'Full screen, runs by itself: the situation log, major events as they are learned' },
    { label: 'Broadcast', href: '/screens/broadcast', about: 'Full screen, runs by itself: the newest news edition, replayed until the next' },
    ...(menuLinks.screens ?? []).map(([label, href, about]) => ({ label, href, about: about ?? '' })),
];
const { mark } = useNewsroom();
</script>

<template>
    <Head :title="title" />
    <div class="min-h-screen">
        <header class="sticky top-0 z-20 border-b border-line bg-surface/95 backdrop-blur">
            <div class="flex flex-wrap items-center gap-x-6 gap-y-2 px-4 py-2">
                <Link href="/" class="text-lg font-semibold tracking-tight">{{ mark[0] }}<span class="text-series-1">{{ mark[1] }}</span></Link>
                <nav class="flex flex-wrap gap-1" aria-label="Sections">
                    <Link v-for="s in sections" :key="s.label" :href="s.href" class="rounded-md px-3 py-1 transition hover:bg-panel"
                        :class="section === s ? 'bg-panel font-medium text-ink' : 'text-ink-2'">{{ s.label }}</Link>
                </nav>
                <!-- the screens open full-screen in a new tab -->
                <div class="relative ml-auto" @mouseenter="keepOpen" @mouseleave="closeSoon">
                    <button class="rounded-md border border-line px-3 py-1 text-sm hover:bg-panel" :aria-expanded="kioskOpen" @click="kioskOpen = !kioskOpen">📺 Screens ▾</button>
                    <!-- top-full + padding (not margin): no gap between the button and the list for the pointer to fall through -->
                    <div v-if="kioskOpen" class="absolute top-full right-0 z-30 w-72 pt-1">
                        <div class="rounded-lg border border-line bg-panel p-1 shadow-lg">
                            <a v-for="k in kiosks" :key="k.href" :href="k.href" target="_blank" class="block rounded-md px-3 py-2 hover:bg-surface" @click="kioskOpen = false">
                                <div class="font-medium">{{ k.label }} ↗</div><div class="text-xs text-ink-3">{{ k.about }}</div></a>
                        </div>
                    </div>
                </div>
                <form class="flex items-center gap-3" role="search" @submit.prevent="search">
                    <input v-model="q" type="search" placeholder="Search places, news, claims…" aria-label="Search"
                        class="w-64 rounded-lg border border-line bg-panel px-3 py-1 text-sm placeholder:text-ink-3" />
                    <span class="text-sm text-ink-3 tabular">UTC {{ clock(now, 'UTC', true) }}</span>
                </form>
            </div>
            <nav v-if="section.tabs.length || section.links" class="flex flex-wrap gap-1 border-t border-line/60 px-4 py-1.5 text-sm" aria-label="Pages">
                <Link v-for="[label, href] in section.tabs" :key="href" :href="href" class="rounded-md px-2.5 py-0.5 transition hover:bg-panel"
                    :class="tabHit(href) ? 'bg-panel text-ink' : 'text-ink-3'">{{ label }}</Link>
                <a v-for="[label, href] in section.links ?? []" :key="href" :href="href" target="_blank" class="rounded-md px-2.5 py-0.5 text-ink-3 hover:bg-panel">{{ label }} ↗</a>
            </nav>
        </header>
        <main class="mx-auto max-w-[1800px] p-4">
            <slot />
        </main>
    </div>
</template>
