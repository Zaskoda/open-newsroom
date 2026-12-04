// A reporter's face: an animal in clothes, drawn as SVG, that is always in a mood. Plain JavaScript, no
// framework: reporter-face.vue wraps it for Vue, and anything else can use it directly.
//
//   import { ReporterFace } from './reporter/reporter-face'
//   const face = new ReporterFace(document.querySelector('#anchor'), {
//     animal: 'bear', outfit: 'suit', extras: ['headset'], mood: 'level', size: 120
//   })
//   face.setMood('grave')        // the next story
//   face.speaking = true         // her mouth moves (to a made-up voice, or setVoice's)
//   face.play('emphasize')       // once, over the mood
//   face.update({ outfit: 'raincoat' })
//   face.destroy()
//
// OPTIONS (constructor and update()):
//   mood       REQUIRED. One of MOODS (moods.js). There is no default and no neutral: creating a face
//              without a mood, or with one that doesn't exist, throws. Set it from the story.
//   animal     one of ANIMALS (animals.js); variant: one of that animal's `variants` (a polar bear)
//   outfit     one of OUTFITS (wardrobe.js); outfitColor, accent: its colors, if not its own
//   hat        one of HATS, or null; hatColor
//   extras     a list from EXTRAS: 'headset', 'glasses'
//   intensity  how strongly she shows the mood: 1 is as written, 0.6 is restrained, 1.3 is the most
//   speaking   true while she's reading: her mouth and head move
//   size       her width: a number of px, or any CSS width. The height follows.
//   framing    'bust' (head and shoulders), 'face' (close on the head, for icons), or 'auto' (the
//              default: 'face' when she's drawn under 72 px wide)
//   motion     'auto' follows the system's reduced-motion setting; 'full' or 'reduced' forces one
//   speed      1 is normal
//   label      her name, for screen readers ("Clare Whitfield")
//   onDone     called with a one-off's name when it finishes
//
// MASKING. She draws outside her own box on purpose: ears, antlers and a hood reach past it. Put her in
// a box with `overflow: hidden` (a lower-third bar, a round avatar frame) and that box's edge is where
// she ends. She can lie over text in the same box.
//
// DRAWING. Built once per look as SVG text, then about sixteen attributes are written per frame, only
// when they change, on one shared requestAnimationFrame loop. A face that's off screen doesn't draw.

import { ANIMALS, paletteOf } from './animals'
import {
  POSE_SIZE,
  SLOTS,
  addOneOff,
  compileOneOff,
  emptyPose,
  fullPose,
  mouthPath,
  speech,
  stepSprings
} from './engine'
import { onFrame } from './frame-loop'
import { MOODS, ONE_OFFS } from './moods'
import { Painter, shade } from './paint'
import { EXTRAS, HATS, OUTFITS } from './wardrobe'

export class ReporterFaceError extends Error {}

const FRAMES = {
  // [x, y, width, height] of the art shown. The head's center is (0, 0); shoulders leave at y = 116.
  bust: [-100, -104, 200, 220],
  face: [-66, -72, 132, 132]
}
/** Under this width (px), framing 'auto' goes close on the face. */
const FACE_UNDER_PX = 72
/** A real voice level older than this (ms) is stale: she goes back to the made-up one. */
const VOICE_STALE_MS = 300
/** The point her head tilts about: the base of her neck. */
const NECK = 46
/** How far a head sits down into its collar, unless the animal says otherwise (`drop`). */
const HEAD_DROP = 8
const LOOK_DEFAULTS = {
  animal: 'bear',
  variant: null,
  outfit: 'sweater',
  outfitColor: null,
  accent: null,
  hat: null,
  hatColor: null,
  extras: []
}
const LOOK_KEYS = Object.keys(LOOK_DEFAULTS)
const TAU = 2 * Math.PI
const clamp = (v, min, max) => Math.min(max, Math.max(min, v))
const random = (min, max) => min + Math.random() * (max - min)
const n = (v) => Math.round(v * 100) / 100
const S = (target, channel) => SLOTS[target][channel]
const moodPoses = {}
const oneOffs = {}
let faces = 0

/**
 * Checks a look and mood without drawing anything: for an admin screen, or before saving a reporter.
 * @returns {string[]} what's wrong, in plain words (empty: all good)
 */
export function problemsWith(options) {
  const problems = []
  const known = (value, table, what) => {
    if (value !== null && value !== undefined && !(value in table)) {
      problems.push(`Unknown ${what} "${value}". Known: ${Object.keys(table).join(', ')}.`)
    }
  }
  if (!options.mood) problems.push(`A reporter needs a mood. Known: ${Object.keys(MOODS).join(', ')}.`)
  else known(options.mood, MOODS, 'mood')
  known(options.animal, ANIMALS, 'animal')
  if (options.variant && options.animal in ANIMALS && !ANIMALS[options.animal].variants?.[options.variant]) {
    problems.push(`The ${options.animal} has no variant "${options.variant}".`)
  }
  known(options.outfit, OUTFITS, 'outfit')
  known(options.hat, HATS, 'hat')
  for (const extra of options.extras ?? []) known(extra, EXTRAS, 'extra')
  return problems
}

export class ReporterFace {
  /**
   * @param {Element} host the element she's drawn in (its contents are replaced)
   * @param {object} options see the top of this file; `mood` is required
   */
  constructor(host, options = {}) {
    const problems = problemsWith({ ...LOOK_DEFAULTS, ...options })
    if (problems.length) throw new ReporterFaceError(problems.join(' '))
    this.host = host
    this.id = `reporter-${++faces}`
    this.options = {
      ...LOOK_DEFAULTS,
      intensity: 1,
      speaking: false,
      size: 120,
      framing: 'auto',
      motion: 'auto',
      speed: 1,
      label: null,
      onDone: null,
      ...options
    }
    this.clock = 0
    this.lastNow = null
    this.visible = true
    this.pose = emptyPose() // this frame's pose, added up
    this.sprung = emptyPose() // the mood's pose, in transit on its springs
    this.velocity = emptyPose()
    this.goal = emptyPose()
    this.settling = false
    this.active = [] // one-offs playing: { compiled, name, start }
    this.look = { x: 0, y: 0, tx: 0, ty: 0 }
    this.headTurn = 0
    this.voice = 0
    this.voiceFed = null
    this.voiceFedAt = 0
    this.written = {} // what was last written to each attribute, so nothing is written twice
    this.px = typeof this.options.size === 'number' ? this.options.size : 120

    this.motionQuery = globalThis.matchMedia?.('(prefers-reduced-motion: reduce)')
    this.systemReduced = Boolean(this.motionQuery?.matches)
    this.onMotion = (event) => (this.systemReduced = event.matches)
    this.motionQuery?.addEventListener?.('change', this.onMotion)

    this.build()
    this.enterMood(this.options.mood, true)
    if (typeof ResizeObserver !== 'undefined') {
      this.resizeObserver = new ResizeObserver(([entry]) => this.measured(entry.contentRect.width))
      this.resizeObserver.observe(this.svg)
    }
    if (typeof IntersectionObserver !== 'undefined') {
      this.viewObserver = new IntersectionObserver(([entry]) => (this.visible = entry.isIntersecting))
      this.viewObserver.observe(this.svg)
    }
    this.draw(0)
    this.stopFrames = onFrame((now) => this.frame(now))
  }

  get reduced() {
    return this.options.motion === 'reduced' || (this.options.motion === 'auto' && this.systemReduced)
  }

  /** What the mood suggests for the frame around her: 'attention', or null. */
  get tint() {
    return MOODS[this.options.mood].tint
  }

  get speaking() {
    return this.options.speaking
  }
  set speaking(on) {
    this.options.speaking = Boolean(on)
  }

  /** Changes any options. A new look is redrawn; a new mood is eased into. */
  update(changes) {
    const next = { ...this.options, ...changes }
    const problems = problemsWith(next)
    if (problems.length) throw new ReporterFaceError(problems.join(' '))
    const before = this.options
    this.options = next
    const lookChanged = LOOK_KEYS.some((key) => String(before[key]) !== String(next[key]))
    if (lookChanged || before.framing !== next.framing || before.size !== next.size || before.label !== next.label) {
      if (typeof next.size === 'number') this.px = next.size
      this.build()
    }
    if (before.mood !== next.mood || before.intensity !== next.intensity) this.enterMood(next.mood)
  }

  /**
   * The next story's mood. An unknown mood throws and she keeps the one she had: she never falls back to
   * a neutral face.
   */
  setMood(mood, intensity = this.options.intensity) {
    this.update({ mood, intensity })
  }

  /**
   * Plays a one-off over the mood.
   * @returns {boolean} whether it played (false: unknown, or skipped for reduced motion)
   */
  play(name) {
    const def = ONE_OFFS[name]
    if (!def || (this.reduced && def.calm === false)) return false
    const flip = Boolean(def.flip) && Math.random() < 0.5
    const key = `${name}${flip ? ':flip' : ''}`
    oneOffs[key] ??= compileOneOff(def, flip)
    // The same one-off again starts over, rather than stacking on itself.
    this.active = this.active.filter((playing) => playing.name !== name)
    this.active.push({ compiled: oneOffs[key], name, start: this.clock })
    return true
  }

  /**
   * Her real voice: how loud it is right now, 0 to 1. Call it as often as you have a level while she
   * speaks. null, or silence from you for VOICE_STALE_MS, hands her mouth back to the made-up voice.
   */
  setVoice(level) {
    this.voiceFed = level === null || level === undefined ? null : clamp(level, 0, 1)
    this.voiceFedAt = performance.now()
  }

  destroy() {
    this.stopFrames?.()
    this.resizeObserver?.disconnect()
    this.viewObserver?.disconnect()
    this.motionQuery?.removeEventListener?.('change', this.onMotion)
    this.host.replaceChildren()
  }

  // ————— moods —————

  enterMood(name, immediately = false) {
    const mood = MOODS[name]
    moodPoses[name] ??= fullPose(mood.pose)
    const intensity = clamp(this.options.intensity ?? 1, 0.5, 1.3)
    for (let slot = 0; slot < POSE_SIZE; slot++) this.goal[slot] = moodPoses[name][slot] * intensity
    if (immediately) {
      this.sprung.set(this.goal)
      this.velocity.fill(0)
    } else {
      this.settling = true
      // People blink as their expression changes; it also hides the first frames of the change.
      if (!this.reduced) this.play('blink')
    }
    this.nextBlink = this.clock + random(...mood.blink)
    this.nextGlance = mood.glance ? this.clock + random(...mood.glance) : Infinity
    this.glanceBack = Infinity
    this.nextTic = this.clock + random(6000, 16000)
    if (!mood.glance) this.look.tx = this.look.ty = 0
    this.svg?.setAttribute('data-mood', name)
    this.svg?.setAttribute('data-tint', mood.tint ?? '')
    this.svg?.setAttribute('aria-label', this.ariaLabel())
  }

  ariaLabel() {
    const animal = ANIMALS[this.options.animal]
    const who = this.options.label ?? `${animal.variants?.[this.options.variant]?.label ?? animal.label} reporter`
    return `${who}, ${MOODS[this.options.mood].label.toLowerCase()}`
  }

  // ————— building the picture —————

  measured(px) {
    if (!(px > 0)) return
    const before = this.framing()
    this.px = px
    if (this.framing() !== before) this.build()
  }

  framing() {
    const { framing } = this.options
    return framing === 'auto' ? (this.px < FACE_UNDER_PX ? 'face' : 'bust') : framing
  }

  /** Draws her from scratch for the current look. Called when the look or the framing changes. */
  build() {
    const { animal: animalName, variant, outfit: outfitName, hat: hatName, extras } = this.options
    const animal = ANIMALS[animalName]
    const c = paletteOf(animalName, variant)
    const p = new Painter(`${this.id}-${(this.builds = (this.builds ?? 0) + 1)}`)
    const ink = c.brow
    const feature = '#2e2330'
    this.animal = animal

    const outfit = OUTFITS[outfitName]
    const worn = outfit.draw(p, {
      color: this.options.outfitColor ?? outfit.color,
      accent: this.options.accent ?? outfit.accent ?? '#ffffff',
      neck: c.neck ?? c.coat
    })
    const neck = p.rect(-13.5, 30, 27, 38, 9, shade(c.neck ?? c.coat, -0.12))

    const hat = hatName ? HATS[hatName] : null
    const fit = animal.hat ?? {}
    const hatArt = hat
      ? `<g transform="translate(0 ${n((fit.y ?? 0) + (animal.top + 46) + (1 - (fit.s ?? 1)) * animal.top)}) scale(${fit.s ?? 1})">${hat.draw(p, this.options.hatColor ?? hat.color)}</g>`
      : ''
    const ears = animal.ears
      ? `<g data-r="earL">${animal.ears.draw(p, c, -1)}</g><g data-r="earR">${animal.ears.draw(p, c, 1)}</g>`
      : ''
    const back = animal.back ? `<g data-r="back">${animal.back(p, c)}</g>` : ''
    const earsOver = hat && fit.earsOver
    const backOver = hat && fit.backOver

    // An eye: its art, clipped between its lids, and a line for when it's shut.
    const eye = animal.eyes
    const clipR = eye.kind === 'dot' ? eye.r * 1.24 : eye.kind === 'iris' ? eye.r + 1.8 : eye.r
    this.eyeR = clipR
    this.pupilTravel = eye.kind === 'sclera' ? eye.r * 0.36 : eye.kind === 'iris' ? 1.4 : 1.5
    const pupilSize = eye.pupil ?? 0.5
    const pupil = (r) =>
      eye.shape === 'slit'
        ? p.flat(`ellipse rx="${n(r * 0.24)}" ry="${n(r * 0.82)}"`, feature)
        : eye.shape === 'bar'
          ? p.flat(
              `rect x="${n(-r * 0.62)}" y="${n(-r * 0.36)}" width="${n(r * 1.24)}" height="${n(r * 0.72)}" rx="${n(r * 0.34)}"`,
              feature
            )
          : p.flat(`circle r="${n(r * pupilSize)}"`, feature)
    const eyeArt =
      eye.kind === 'sclera'
        ? p.flat(`circle r="${eye.r}"`, '#ffffff') +
          `<g data-r="pupil$">${pupil(eye.r)}${p.flat(`circle cx="${n(eye.r * 0.16)}" cy="${n(-eye.r * 0.18)}" r="${n(eye.r * 0.15)}"`, '#ffffff')}</g>`
        : eye.kind === 'iris'
          ? p.flat(`circle r="${n(eye.r + 1.8)}"`, c.rim ?? '#3a2a20') +
            `<g data-r="pupil$">${p.circle(0, 0, eye.r, c.iris ?? '#f6c12f')}${pupil(eye.r)}${p.flat(`circle cx="${n(eye.r * 0.3)}" cy="${n(-eye.r * 0.34)}" r="${n(eye.r * 0.2)}"`, '#ffffff')}</g>`
          : `<g data-r="pupil$">${p.flat(`ellipse rx="${eye.r}" ry="${n(eye.r * 1.24)}"`, feature)}${p.flat(`circle cx="${n(eye.r * 0.32)}" cy="${n(-eye.r * 0.42)}" r="${n(eye.r * 0.3)}"`, '#ffffff')}</g>`
    const eyes = [-1, 1]
      .map((k) => {
        const side = k < 0 ? 'L' : 'R'
        return (
          `<g data-r="eye${side}" transform="translate(${k * eye.x} ${eye.y})">` +
          `<g clip-path="url(#${p.prefix}-lid${side})">${eyeArt.replace('$', side)}</g>` +
          `<path data-r="lash${side}" d="M${-clipR},0 Q0,${n(clipR * 0.5)} ${clipR},0" fill="none" stroke="${c.lash ?? (eye.kind === 'sclera' ? c.dark : feature)}" stroke-width="2.6" stroke-linecap="round" opacity="0"/>` +
          '</g>'
        )
      })
      .join('')
    const lidClips = ['L', 'R']
      .map(
        (side) =>
          `<clipPath id="${p.prefix}-lid${side}"><rect data-r="lid${side}" x="${-clipR * 2}" y="-1" width="${clipR * 4}" height="2"/></clipPath>`
      )
      .join('')

    const brow = animal.brows
    const browArt = brow.wedge
      ? (k) =>
          p.flat(
            `path d="M${k * -brow.half},${-brow.weight * 0.7} L${k * brow.half},${-brow.weight * 0.2} Q${k * (brow.half + 2)},${brow.weight * 0.3} ${k * brow.half},${brow.weight * 0.6} L${k * -brow.half},${brow.weight * 0.5} Z"`,
            ink
          )
      : () => p.line(`M${-brow.half},0 L${brow.half},0`, ink, brow.weight)
    const brows = [-1, 1].map((k) => `<g data-r="brow${k < 0 ? 'L' : 'R'}">${browArt(k)}</g>`).join('')

    const mouth = animal.mouth
    const mouthArt =
      mouth.kind === 'beak'
        ? `<g data-r="beak">${mouth.lower(p, c)}</g>`
        : `<g transform="translate(0 ${mouth.y})">` +
          `<path data-r="mouth" fill="#4a1f2e" stroke="${c.mouth ?? shade(c.nose ?? feature, -0.1)}" stroke-width="3" stroke-linejoin="round" stroke-linecap="round"/>` +
          `<g clip-path="url(#${p.prefix}-mouth)" data-r="inside" opacity="0"><rect x="${-mouth.half}" y="${-mouth.half}" width="${mouth.half * 2}" height="${n(mouth.half * 1.16)}" fill="#ffffff"/><ellipse cx="0" cy="${n(mouth.half * 2.1)}" rx="${n(mouth.half * 0.7)}" ry="${n(mouth.half * 0.8)}" fill="#e8798f"/></g>` +
          '</g>'
    const mouthClip =
      mouth.kind === 'lips' ? `<clipPath id="${p.prefix}-mouth"><path data-r="mouthClip"/></clipPath>` : ''

    const glasses = extras.includes('glasses') ? EXTRAS.glasses.draw(p, EXTRAS.glasses.color, eye) : ''
    // A headset's band goes over the head, or behind it where it would cross the eyes.
    const wears = animal.headset ?? {}
    const headset = extras.includes('headset')
      ? EXTRAS.headset.draw(p, EXTRAS.headset.color, { cheek: animal.cheek, top: wears.top ?? animal.top })
      : { band: '', cups: '' }

    const head =
      (wears.behind ? headset.band : '') +
      (hat && fit.behind ? hatArt : '') +
      (backOver ? '' : back) +
      (earsOver ? '' : ears) +
      `<g data-r="skull">${animal.skull(p, c)}</g>` +
      (hat && !fit.behind ? hatArt : '') +
      (backOver ? back : '') +
      (earsOver ? ears : '') +
      `<g data-r="face">${animal.mask ? animal.mask(p, c) : ''}${eyes}${brows}<g data-r="snout">${animal.snout ? animal.snout(p, c) : ''}${mouthArt}${animal.over ? animal.over(p, c) : ''}</g>${glasses}</g>` +
      (wears.behind ? '' : headset.band) +
      headset.cups

    const [x, y, w, h] = FRAMES[this.framing()]
    const width = typeof this.options.size === 'number' ? `${this.options.size}px` : this.options.size
    this.host.innerHTML =
      `<svg class="reporter-face" xmlns="http://www.w3.org/2000/svg" viewBox="${x} ${y} ${w} ${h}" role="img" overflow="visible" style="display:block;overflow:visible;width:${width};height:auto;aspect-ratio:${w} / ${h}">` +
      // The gradients are collected as the art is drawn, so they're written last, into the text.
      `<defs>${lidClips}${mouthClip}${p.defs()}</defs>` +
      `<g data-r="body">${worn.behind ?? ''}${neck}${worn.front}</g>` +
      `<g data-r="head">${head}</g>` +
      '</svg>'
    this.svg = this.host.firstElementChild
    this.parts = {}
    for (const el of this.svg.querySelectorAll('[data-r]')) this.parts[el.getAttribute('data-r')] = el
    this.written = {}
    this.svg.setAttribute('data-mood', this.options.mood)
    this.svg.setAttribute('data-tint', MOODS[this.options.mood].tint ?? '')
    this.svg.setAttribute('aria-label', this.ariaLabel())
    this.resizeObserver?.disconnect()
    this.resizeObserver?.observe(this.svg)
    this.viewObserver?.disconnect()
    this.viewObserver?.observe(this.svg)
    if (this.sprung) this.render(this.pose)
  }

  // ————— every frame —————

  frame(now) {
    const dt = this.lastNow === null ? 16 : Math.min(100, now - this.lastNow)
    this.lastNow = now
    if (!this.visible) return
    this.draw(dt * this.options.speed)
  }

  /** Advances the clock by dt (ms), works out her pose, and writes it. */
  draw(dt) {
    const t = (this.clock += dt)
    const pose = this.pose
    const mood = MOODS[this.options.mood]
    const calm = this.reduced
    const motion = calm ? 0.3 : 1

    if (this.settling) this.settling = stepSprings(this.sprung, this.velocity, this.goal, dt, calm)
    pose.set(this.sprung)

    // Breathing, and the easy drift of a head that's waiting.
    const breath = Math.sin((TAU * t) / 3900)
    pose[S('body', 'y')] += -0.7 * breath * motion
    pose[S('head', 'y')] += -0.45 * Math.sin((TAU * t) / 3900 - 0.5) * motion
    const sway = mood.sway * motion
    pose[S('head', 'r')] += 1.1 * sway * Math.sin((TAU * t) / 5300)
    pose[S('head', 'x')] += 0.8 * sway * Math.sin((TAU * t) / 7100 + 1)
    pose[S('head', 'turn')] += 1.2 * sway * Math.sin((TAU * t) / 6100 + 2)

    this.events(t, dt, mood, calm)
    pose[S('look', 'x')] += this.look.x
    pose[S('look', 'y')] += this.look.y
    pose[S('head', 'turn')] += this.headTurn

    if (this.options.speaking) this.speak(pose, t, dt, mood)
    else this.voice += (0 - this.voice) * (1 - Math.exp(-dt / 90))

    // One-offs, over everything.
    let kept = 0
    for (const playing of this.active) {
      const progress = (t - playing.start) / playing.compiled.def.duration
      if (progress >= 1) {
        this.options.onDone?.(playing.name)
        continue
      }
      addOneOff(pose, playing.compiled, progress)
      this.active[kept++] = playing
    }
    this.active.length = kept

    this.render(pose)
  }

  /** What she does on her own: blinks, looks aside, flicks an ear. */
  events(t, dt, mood, calm) {
    if (t >= this.nextBlink) {
      this.play('blink')
      this.nextBlink = t + random(...mood.blink)
    }
    if (mood.tics && this.animal.ears && !calm && t >= this.nextTic) {
      this.play('earFlick')
      this.nextTic = t + random(7000, 18000)
    }
    const look = this.look
    if (t >= this.nextGlance) {
      look.tx = random(-0.9, 0.9)
      look.ty = random(-0.3, 0.3)
      this.nextGlance = t + random(...mood.glance)
      this.glanceBack = t + random(700, 2000)
    } else if (t >= this.glanceBack) {
      look.tx = look.ty = 0
      this.glanceBack = Infinity
    }
    const quick = 1 - Math.exp(-dt / 60)
    look.x += (look.tx - look.x) * quick
    look.y += (look.ty - look.y) * quick
    // Her head turns after her eyes, a beat late.
    this.headTurn += ((calm ? 0 : look.x * 2.6) - this.headTurn) * (1 - Math.exp(-dt / 280))
  }

  /** Her mouth and head, moving to her voice: the real one if it's being fed, else a made-up one. */
  speak(pose, t, dt, mood) {
    const real = this.voiceFed !== null && performance.now() - this.voiceFedAt < VOICE_STALE_MS
    const level = real ? this.voiceFed : speech(t)
    // A mouth opens faster than it closes.
    this.voice += (level - this.voice) * (1 - Math.exp(-dt / (level > this.voice ? 35 : 95)))
    const v = this.voice * mood.energy
    pose[S('mouth', 'open')] += 0.78 * v
    pose[S('mouth', 'width')] += -0.14 * v
    pose[S('head', 'pitch')] += 0.9 * v * (this.reduced ? 0.3 : 1)
    pose[S('body', 'y')] += -0.35 * v
    const stress = Math.max(0, v - 0.55)
    pose[S('browL', 'y')] += -2.4 * stress
    pose[S('browR', 'y')] += -2.4 * stress
  }

  /** Writes an attribute if it changed. */
  write(part, attribute, value) {
    const key = `${part} ${attribute}`
    if (this.written[key] === value) return
    this.written[key] = value
    this.parts[part]?.setAttribute(attribute, value)
  }

  render(pose) {
    if (!this.parts) return
    const animal = this.animal
    const turn = pose[S('head', 'turn')]
    const pitch = pose[S('head', 'pitch')]
    const grow = 1 + pose[S('head', 's')]

    this.write('body', 'transform', `translate(0 ${n(pose[S('body', 'y')])})`)
    this.write(
      'head',
      'transform',
      `translate(${n(pose[S('head', 'x')])} ${n(pose[S('head', 'y')] + pose[S('body', 'y')] * 0.6 + (animal.drop ?? HEAD_DROP))}) rotate(${n(pose[S('head', 'r')])} 0 ${NECK}) translate(0 ${NECK}) scale(${n(grow)}) translate(0 ${-NECK})`
    )
    // Turning her head: her face slides across her skull, and what's behind it goes the other way.
    this.write('face', 'transform', `translate(${n(turn)} ${n(pitch)})`)
    this.write('snout', 'transform', `translate(${n(turn * 0.4)} ${n(pitch * 0.4)})`)
    this.write('back', 'transform', `translate(${n(-turn * 0.5)} ${n(-pitch * 0.35)})`)
    if (animal.ears) {
      const [px, py] = animal.ears.pivot
      for (const [side, k] of [
        ['L', -1],
        ['R', 1]
      ]) {
        const angle = -k * pose[S(`ear${side}`, 'r')] * animal.ears.range
        this.write(
          `ear${side}`,
          'transform',
          `translate(${n(-turn * 0.45)} ${n(-pitch * 0.3)}) rotate(${n(angle)} ${k * px} ${py})`
        )
      }
    }

    const eye = animal.eyes
    const brow = animal.brows
    const R = this.eyeR
    const lookX = clamp(pose[S('look', 'x')], -1.2, 1.2) * this.pupilTravel
    const lookY = clamp(pose[S('look', 'y')], -1.2, 1.2) * this.pupilTravel
    for (const [side, k] of [
      ['L', -1],
      ['R', 1]
    ]) {
      const target = `eye${side}`
      // The open band of the eye: from the upper lid's edge down to the lower lid's.
      const top = -R * clamp(0.92 * (1 + pose[S(target, 'lid')]), 0, 1.1)
      const bottom = Math.max(top, R * clamp(1 - 1.15 * pose[S(target, 'under')], -0.2, 1.05))
      this.write(`lid${side}`, 'transform', `matrix(1 0 0 ${n((bottom - top) / 2)} 0 ${n((top + bottom) / 2)})`)
      this.write(`lash${side}`, 'opacity', bottom - top < R * 0.22 ? '1' : '0')
      this.write(`lash${side}`, 'transform', `translate(0 ${n((top + bottom) / 2)})`)
      this.write(target, 'transform', `translate(${k * eye.x} ${eye.y}) scale(${n(1 + pose[S(target, 'wide')])})`)
      this.write(`pupil${side}`, 'transform', `translate(${n(lookX)} ${n(lookY)})`)
      const b = `brow${side}`
      const rest = brow.rest ?? { y: 0, r: 0 }
      this.write(
        b,
        'transform',
        `translate(${k * eye.x} ${n(brow.y + rest.y + pose[S(b, 'y')])}) rotate(${n(-k * (rest.r + pose[S(b, 'r')]))})`
      )
    }

    const open = clamp(pose[S('mouth', 'open')], 0, 1.15)
    if (animal.mouth.kind === 'beak') {
      const [hx, hy] = animal.mouth.hinge
      this.write(
        'beak',
        'transform',
        `translate(0 ${n(open * (animal.mouth.fall ?? 3))}) rotate(${n(open * animal.mouth.swing)} ${hx - 9} ${hy})`
      )
    } else {
      const d = mouthPath(
        animal.mouth.half,
        clamp(pose[S('mouth', 'curve')], -1.2, 1.2),
        open * animal.mouth.depth,
        pose[S('mouth', 'width')],
        pose[S('mouth', 'skew')]
      )
      this.write('mouth', 'd', d)
      this.write('mouthClip', 'd', d)
      this.write('inside', 'opacity', String(n(clamp((open - 0.12) / 0.2, 0, 1))))
    }
  }
}
