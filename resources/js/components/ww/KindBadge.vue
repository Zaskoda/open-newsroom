<script setup lang="ts">
/**
 * What KIND of information something is, always as words (never colour alone):
 * News (reported by outlets) · Official (what governments say) · Local · Claim (unverified) ·
 * Social (posts) · Odds (bets: beliefs) · Data (measured) · Interest (your subjects).
 */
import { computed } from 'vue';

const props = defineProps<{ kind: string }>();
const KINDS: Record<string, [string, string]> = {
    news: ['News', '#5b8def'], aggregator: ['News', '#5b8def'], official: ['Official', '#a78bfa'], local: ['Local', '#2dd4bf'],
    claim: ['Claim · unverified', '#f08c3a'], social: ['Social', '#f472b6'], attention: ['Attention', '#f472b6'], odds: ['Odds', '#e8c547'],
    data: ['Data', '#8a94a6'], interest: ['Interest', '#34d399'], interests: ['Interest', '#34d399'], cyber: ['Cyber', '#e66767'],
    cyber_products: ['Cyber', '#e66767'], web: ['Web', '#8a94a6'], Wikipedia: ['Wikipedia', '#c9ced8'],
};
const k = computed(() => KINDS[props.kind] ?? [props.kind, '#8a94a6']);
</script>

<template>
    <span class="inline-block rounded border px-1.5 align-middle text-xs leading-5 whitespace-nowrap"
        :style="{ color: k[1], borderColor: k[1] + '66', background: k[1] + '14' }">{{ k[0] }}</span>
</template>
