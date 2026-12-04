<template>
  <!--
    A reporter's face, for Vue: a thin wrapper around ReporterFace (reporter-face.js, whose header
    documents every option). Props are its options; `mood` is required and has no default.

      <reporter-face animal="bear" outfit="suit" :extras="['headset']" mood="grave" :speaking="reading" :size="120" ref="face" />
      this.$refs.face.play('emphasize')
      this.$refs.face.setVoice(level)

    Emits 'done' with a one-off's name when it finishes. An unknown mood or part is reported as an error
    and she keeps the look and mood she had: she never falls back to a neutral face.
  -->
  <span ref="host" class="reporter-face-host" />
</template>

<script>
import { ReporterFace } from './reporter-face'

const LOOK = ['animal', 'variant', 'outfit', 'outfitColor', 'accent', 'hat', 'hatColor', 'extras']
const OTHER = ['mood', 'intensity', 'speaking', 'size', 'framing', 'motion', 'speed', 'label']

export default {
  name: 'ReporterFace',
  props: {
    mood: { type: String, required: true },
    animal: { type: String, default: 'bear' },
    variant: { type: String, default: null },
    outfit: { type: String, default: 'sweater' },
    outfitColor: { type: String, default: null },
    accent: { type: String, default: null },
    hat: { type: String, default: null },
    hatColor: { type: String, default: null },
    extras: { type: Array, default: () => [] },
    intensity: { type: Number, default: 1 },
    speaking: { type: Boolean, default: false },
    size: { type: [Number, String], default: 120 },
    framing: { type: String, default: 'auto' },
    motion: { type: String, default: 'auto' },
    speed: { type: Number, default: 1 },
    label: { type: String, default: null }
  },
  emits: ['done'],
  computed: {
    options() {
      return Object.fromEntries([...LOOK, ...OTHER].map((key) => [key, this[key]]))
    }
  },
  watch: {
    options: {
      deep: true,
      handler(options) {
        try {
          if (this.face) this.face.update(options)
          else this.create()
        } catch (error) {
          console.error(error)
        }
      }
    }
  },
  mounted() {
    try {
      this.create()
    } catch (error) {
      // No face is better than a neutral one: a reporter without a mood isn't drawn.
      console.error(error)
    }
  },
  beforeUnmount() {
    this.face?.destroy()
  },
  methods: {
    create() {
      this.face = new ReporterFace(this.$refs.host, { ...this.options, onDone: (name) => this.$emit('done', name) })
    },
    /** Plays a one-off (moods.js ONE_OFFS) and returns whether it played. */
    play(name) {
      return this.face?.play(name) ?? false
    },
    /** Her real voice level, 0 to 1 (null: back to the made-up voice). */
    setVoice(level) {
      this.face?.setVoice(level)
    }
  }
}
</script>

<style>
.reporter-face-host {
  display: inline-block;
  line-height: 0;
}
</style>
