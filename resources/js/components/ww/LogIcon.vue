<script setup lang="ts">
/**
 * Category icon in a severity-coloured disc. Severity is never colour alone:
 * the log row also prints its label (CRITICAL / IMPORTANT / NOTABLE).
 */
import {
    Activity, Bitcoin, Bomb, CloudSun, Droplets, Factory, Flame, HeartPulse, Landmark, MapPin, Mountain, Newspaper,
    Eye, Luggage, MessageSquareQuote, Plane, Rocket, Scale, ServerCrash, ShieldAlert, Siren, Sun, Tornado, TrendingDown, TrendingUp, TriangleAlert, Waves, Wind, WifiOff,
} from '@lucide/vue';
import { computed } from 'vue';

const props = withDefaults(defineProps<{ category: string; severity: number; size?: number }>(), { size: 56 });

const ICONS: Record<string, unknown> = {
    conflict: Bomb, terror: Siren, earthquake: Activity, tsunami: Waves, storm: Tornado, flood: Droplets, fire: Flame,
    volcano: Mountain, disaster: TriangleAlert, space: Sun, launch: Rocket, markets_up: TrendingUp, markets_down: TrendingDown,
    crypto: Bitcoin, politics: Landmark, health: HeartPulse, outage: ServerCrash, weather: CloudSun, kite: Wind,
    air: Factory, aircraft: Plane, local: MapPin, news: Newspaper, cyber: ShieldAlert, internet: WifiOff, odds: Scale, attention: Eye, warning: TriangleAlert, travel: Luggage, official: Landmark, claim: MessageSquareQuote,
};
const icon = computed(() => ICONS[props.category] ?? Newspaper);
const color = computed(() => ['var(--color-ink-3)', 'var(--color-warning)', 'var(--color-serious)', 'var(--color-critical)'][props.severity] ?? 'var(--color-ink-3)');
</script>

<template>
    <span class="inline-flex shrink-0 items-center justify-center rounded-full"
        :style="{ width: `${size}px`, height: `${size}px`, color,
            background: `color-mix(in oklab, ${color} ${severity ? 18 : 10}%, transparent)`,
            boxShadow: severity === 3 ? `0 0 0 3px ${color}` : 'none' }"
        :title="category.replace('_', ' ')">
        <component :is="icon" :size="Math.round(size * 0.55)" :stroke-width="2" aria-hidden="true" />
    </span>
</template>
