<script setup lang="ts">
/**
 * A reporter delivering a line, like a character's dialogue box: the face in a round frame on the right (masked
 * by it: ears and antlers stay inside), the words beside it. With no text it is just the face. Used on the
 * kiosks, floating over the slides and staying put while they change behind.
 */
import { ref } from 'vue';
import ReporterFace from '@/components/reporter/reporter-face.vue';
import { bind } from '@/lib/reporters';
import type { FaceHandle, Look, Mood } from '@/lib/reporters';

const props = withDefaults(defineProps<{ look: Look; mood: Mood; text?: string | null; speaker?: string | null; role?: string | null; size?: string; speaking?: boolean; tint?: boolean }>(),
    { size: '12vh', speaking: false });
const face = ref<FaceHandle | null>(null);
defineExpose({ face, play: (n: string) => face.value?.play(n) ?? false, setVoice: (l: number | null) => face.value?.setVoice(l) });
void props;
</script>

<template>
    <div class="flex items-end gap-[1.6vh]">
        <transition enter-active-class="transition duration-300" enter-from-class="opacity-0 translate-x-4" leave-active-class="transition duration-300" leave-to-class="opacity-0 translate-x-4">
            <div v-if="text" class="mb-[1vh] max-w-[46vw] rounded-2xl border border-white/10 bg-black/70 px-[2.2vh] py-[1.4vh] shadow-2xl backdrop-blur">
                <div v-if="speaker" class="mb-[0.4vh] text-[2vh] font-semibold tracking-wide text-ink-3 uppercase">{{ speaker }}<span v-if="role" class="font-normal normal-case"> · {{ role }}</span></div>
                <p class="text-[3vh] leading-snug">{{ text }}</p>
            </div>
        </transition>
        <div class="shrink-0 overflow-hidden rounded-full border-2 bg-[radial-gradient(circle,#24304a_0%,#121826_75%)]"
            :class="tint || mood === 'urgent' ? 'border-critical' : 'border-white/15'" :style="{ width: size, height: size }">
            <ReporterFace ref="face" v-bind="bind(look)" :mood="mood" :speaking="speaking" :size="size" framing="bust" :label="speaker ?? undefined" class="block" />
        </div>
    </div>
</template>
