<script setup lang="ts">
/**
 * Ask the analyst about everything the newsroom knows. Each question is queued with the other AI
 * work and answered from a fresh briefing + a search of the last week's headlines and claims.
 * Local models are slow: the page checks every few seconds until the answer arrives.
 */
import { Link, router, usePoll } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import AppLayout from '@/components/ww/AppLayout.vue';
import Card from '@/components/ww/Card.vue';
import { useNewsroom } from '@/composables/useNewsroom';
import { useNow } from '@/composables/useNow';
import { relative, writtenBy } from '@/lib/format';
import { markdown } from '@/lib/markdown';
import ReporterFace from '@/components/reporter/reporter-face.vue';
import { bind, faceOf, moodOfText } from '@/lib/reporters';
import type { FaceHandle, Mood } from '@/lib/reporters';

interface Message { id: number; question: string; answer: string | null; status: 'queued' | 'thinking' | 'done' | 'failed';
    model: string | null; seconds: number | null; context: string | null; at: string }
const { name: newsroomName, home: homeNames } = useNewsroom();
const props = defineProps<{ conversation: string; messages: Message[]; queueAhead: number;
    conversations: { conversation: string; first: string; last: string; n: number }[] }>();

const pending = computed(() => props.messages.some((m) => m.status === 'queued' || m.status === 'thinking'));
const { start, stop } = usePoll(4000, { only: ['messages', 'queueAhead', 'conversations'] }, { autoStart: false });
watch(pending, (p) => (p ? start() : stop()), { immediate: true });

const now = useNow(1000);
const question = ref('');
const sending = ref(false);
const shown = ref<number | null>(null);
const end = ref<HTMLElement | null>(null);
const scrollDown = () => nextTick(() => end.value?.scrollIntoView({ behavior: 'smooth', block: 'nearest' }));
onMounted(scrollDown);
watch(() => props.messages.length, scrollDown);

function send() {
    const q = question.value.trim();
    if (!q || sending.value) return;
    sending.value = true;
    router.post('/ask', { question: q, conversation: props.conversation }, {
        preserveScroll: true,
        onSuccess: () => { question.value = ''; },
        onFinish: () => { sending.value = false; scrollDown(); },
    });
}
// Who answers (the `analyst` face: the main anchor unless the pack has an analyst): curious while you type (a nod now and then) and while she thinks; level while she waits in line;
// her answer's own mood while she gives it and after; concerned if it failed. Never neutral.
const helper = faceOf('analyst');
const face = ref<FaceHandle | null>(null);
const typing = ref(false);
let typingTimer: ReturnType<typeof setTimeout>;
let lastNod = 0;
const talkingUntil = ref(0);
function onKey() {
    typing.value = true;
    if (Date.now() - lastNod > 4000) { face.value?.play('nod'); lastNod = Date.now(); }
    clearTimeout(typingTimer); typingTimer = setTimeout(() => (typing.value = false), 1500);
}
const last = computed(() => props.messages.at(-1));
const helperMood = computed<Mood>(() => {
    const st = askState.value;
    if (st === 'thinking' || st === 'listening') return 'curious';
    if (st === 'waiting') return 'level';
    if (st === 'annoyed') return 'concerned';
    return moodOfText(last.value?.answer, 'warm');
});
const askState = computed(() => {
    const m = last.value;
    if (m?.status === 'thinking') return 'thinking';
    if (m?.status === 'queued') return 'waiting';
    if (now.value.getTime() < talkingUntil.value) return 'talking';
    if (m?.status === 'failed' && now.value.getTime() - Date.parse(m.at) < 600_000) return 'annoyed';
    return typing.value ? 'listening' : 'idle';
});
watch(() => last.value?.status, (st, prev) => {
    if (prev && prev !== st && st === 'done') { face.value?.play('emphasize'); talkingUntil.value = Date.now() + 7000; }
    if (prev && prev !== st && st === 'failed') face.value?.play('shake');
});
const newConversation = () => router.visit(`/ask?c=${crypto.randomUUID()}`);
const waited = (iso: string) => Math.round((now.value.getTime() - Date.parse(iso)) / 1000);
const EXAMPLES = ['What are the biggest stories today, and how are they connected?', `Anything I should know about ${homeNames.value.region || homeNames.value.local} this week?`,
    'What has happened with Iran and the Strait of Hormuz?', 'Which claims are circulating again, and where did they come from?'];
</script>

<template>
    <AppLayout title="Ask">
        <div class="grid gap-4 xl:grid-cols-[3fr_1fr]">
            <Card :title="`Ask ${helper.member?.name ?? newsroomName}`" :note="`answers from what ${newsroomName} knows right now · local models take a few minutes`">
                <!-- fits the window: the history scrolls inside, the question box always stays in view -->
                <div class="flex h-[calc(100vh-13rem)] min-h-[24rem] flex-col">
                    <div v-if="!messages.length" class="mb-4 text-sm text-ink-3">
                        <p class="mb-2">Ask about anything on the dashboard: news, official statements, {{ homeNames.local }}, hazards, markets, cyber, odds and
                            searches, tracked claims, weather. The analyst reads a fresh briefing plus a search of the last 7 days for your words.</p>
                        <div class="flex flex-wrap gap-2">
                            <button v-for="e in EXAMPLES" :key="e" class="rounded-full border border-line px-3 py-1 text-xs hover:border-ink-3" @click="question = e">{{ e }}</button>
                        </div>
                    </div>

                    <div class="min-h-0 flex-1 space-y-5 overflow-y-auto pr-2">
                        <div v-for="m in messages" :key="m.id">
                            <div class="ml-auto w-fit max-w-[85%] rounded-lg bg-series-1/15 px-3 py-2 text-sm">{{ m.question }}</div>
                            <div class="mt-2 max-w-[92%] rounded-lg border border-line bg-panel px-3 py-2 text-sm">
                                <template v-if="m.status === 'done' || m.status === 'failed'">
                                    <div class="prose-ww" :class="{ 'text-critical': m.status === 'failed' }" v-html="markdown(m.answer ?? '')" />
                                    <div class="mt-2 flex flex-wrap items-center gap-3 text-xs text-ink-3">
                                        <span>{{ writtenBy(m.model) }} · {{ m.seconds }}s · {{ relative(m.at) }}</span>
                                        <button v-if="m.context" class="text-series-1" @click="shown = shown === m.id ? null : m.id">
                                            {{ shown === m.id ? 'hide' : 'what it read' }} ({{ Math.round(m.context.length / 4) }} tokens)</button>
                                    </div>
                                    <pre v-if="shown === m.id" class="mt-2 max-h-96 overflow-auto rounded bg-surface p-2 text-xs whitespace-pre-wrap text-ink-2">{{ m.context }}</pre>
                                </template>
                                <div v-else class="flex items-center gap-2 text-ink-3">
                                    <span class="inline-block size-2 animate-pulse rounded-full bg-series-1" />
                                    <span v-if="m.status === 'queued'">Waiting in line{{ queueAhead ? ` behind ${queueAhead} other AI job${queueAhead > 1 ? 's' : ''}` : '' }}… ({{ waited(m.at) }}s)</span>
                                    <span v-else>Reading the briefing and thinking… ({{ waited(m.at) }}s, usually 2–5 minutes)</span>
                                </div>
                            </div>
                        </div>
                        <div ref="end" />
                    </div>

                <div class="sticky bottom-0 mt-4 flex items-center gap-4 border-t border-line bg-panel pt-3">
                    <div class="h-[84px] w-[84px] shrink-0 overflow-hidden rounded-full border border-white/10 bg-[radial-gradient(circle,#24304a_0%,#121826_75%)]">
                        <ReporterFace ref="face" v-bind="bind(helper.look)" :mood="helperMood" :speaking="askState === 'talking'" :size="84" framing="bust" :label="helper.member?.name ?? newsroomName" />
                    </div>
                    <p class="text-sm text-ink-2">{{ askState === 'thinking' ? 'Reading the briefing. One moment.' : askState === 'waiting' ? 'Your question is in line behind other work.'
                        : askState === 'listening' ? 'Go on.' : askState === 'annoyed' ? 'That one failed. Ask again?' : askState === 'talking' ? 'Here is what I found.' : 'Ask me about anything on the dashboard.' }}</p>
                </div>
                    <p v-if="($page.props.errors as any)?.question" class="text-sm text-warning">{{ ($page.props.errors as any).question }}</p>
                    <form class="flex gap-2 bg-panel pb-1" @submit.prevent="send">
                        <textarea v-model="question" rows="2" placeholder="Ask a question… (Enter to send, Shift+Enter for a new line)"
                            class="flex-1 resize-none rounded-lg border border-line bg-surface p-2 text-sm"
                            @keydown="onKey" @keydown.enter.exact.prevent="send" />
                        <button type="submit" :disabled="!question.trim() || sending"
                            class="rounded-lg bg-series-1 px-4 font-semibold text-black disabled:opacity-40">Ask</button>
                    </form>
                </div>
            </Card>

            <Card title="Conversations">
                <button class="mb-3 w-full rounded-lg border border-line px-3 py-1.5 text-sm hover:border-ink-3" @click="newConversation">+ New conversation</button>
                <ul class="space-y-1.5 text-sm">
                    <li v-for="c in conversations" :key="c.conversation">
                        <Link :href="`/ask?c=${c.conversation}`" class="block truncate rounded px-2 py-1 hover:bg-surface"
                            :class="c.conversation === conversation ? 'bg-series-1/10 text-ink' : 'text-ink-2'">{{ c.first }}</Link>
                        <div class="px-2 text-xs text-ink-3">{{ c.n }} question{{ c.n > 1 ? 's' : '' }} · {{ relative(c.last.replace(' ', 'T') + 'Z') }}</div>
                    </li>
                </ul>
                <p class="mt-4 text-xs text-ink-3">Follow-up questions see the last three answers in the same conversation.
                    To use Claude instead of the local model, switch the "Ask page" job on the admin page.</p>
            </Card>
        </div>
    </AppLayout>
</template>
