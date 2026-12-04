<script setup lang="ts">
import type { Bands } from '@/types/ww';

defineProps<{ bands: Bands | null; big?: boolean }>();
// Band ratings are a status (good/fair/poor): colour + the word itself.
const role = (v: string) => ({ Good: 'good', Fair: 'warning', Poor: 'critical' })[v] ?? 'good';
</script>

<template>
    <div v-if="bands">
        <table class="w-full" :class="big ? 'text-2xl' : 'text-sm'">
            <thead class="text-ink-3" :class="big ? 'text-base' : 'text-xs'">
                <tr><th class="pb-1 text-left font-normal">HF band</th><th class="pb-1 text-left font-normal">☀ Day</th><th class="pb-1 text-left font-normal">☾ Night</th></tr>
            </thead>
            <tbody>
                <tr v-for="(v, name) in bands.bands" :key="name" class="border-t border-line">
                    <td class="py-1 text-ink-2 tabular">{{ name }}</td>
                    <td v-for="t in ['day', 'night'] as const" :key="t" class="py-1">
                        <span class="inline-flex items-center gap-1.5">
                            <span class="inline-block h-2 w-2 rounded-full" :style="{ background: `var(--color-${role(v[t])})` }" />{{ v[t] }}
                        </span>
                    </td>
                </tr>
            </tbody>
        </table>
        <dl class="mt-3 grid grid-cols-3 gap-2 text-center" :class="big ? 'text-xl' : 'text-xs'">
            <div><dt class="text-ink-3">Solar flux</dt><dd class="font-semibold tabular" :class="big ? 'text-4xl' : 'text-lg'">{{ bands.solar_flux }}</dd></div>
            <div><dt class="text-ink-3">Sunspots</dt><dd class="font-semibold tabular" :class="big ? 'text-4xl' : 'text-lg'">{{ bands.sunspots }}</dd></div>
            <div><dt class="text-ink-3">A / K</dt><dd class="font-semibold tabular" :class="big ? 'text-4xl' : 'text-lg'">{{ bands.a_index }} / {{ bands.k_index }}</dd></div>
            <div><dt class="text-ink-3">X-ray</dt><dd class="tabular">{{ bands.xray }}</dd></div>
            <div><dt class="text-ink-3">Solar wind</dt><dd class="tabular">{{ Math.round(bands.solar_wind) }} km/s</dd></div>
            <div><dt class="text-ink-3">Noise</dt><dd class="tabular">{{ bands.signal_noise }}</dd></div>
        </dl>
        <div class="mt-2 text-xs text-ink-3">Geomagnetic field: {{ bands.geomag_field.toLowerCase() }} · data: HamQSL / N0NBH</div>
    </div>
    <div v-else class="text-sm text-ink-3">Waiting for band data…</div>
</template>
