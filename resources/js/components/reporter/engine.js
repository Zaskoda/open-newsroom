// The moving parts of a reporter's face, as numbers. reporter-face.js draws them; moods.js says where
// they sit for each mood. Nothing here knows what animal it is moving.
//
// POSES. A pose says how far each target moves from rest. Targets and their channels:
//   head     x, y (move), r (tilt, degrees), s (toward you: 0.05 is 5% bigger), turn, pitch (turn the
//            head in depth: the face slides across the skull, the ears the other way; +turn looks to
//            the reader's right, +pitch down)
//   earL, earR, ears   r: degrees, + is up and alert, - is down and back. An animal scales this by how
//            much its ears can say (a rabbit's a lot, a moose's a little).
//   browL, browR, brows   y (- is raised), r (+ is the inner end down: a frown; - the inner end up: worry)
//   eyeL, eyeR, eyes   lid (the upper lid: 0 at rest, -1 shut), under (the lower lid: 0 at rest, 1 fully
//            raised, as in a smile), wide (0.1 is 10% bigger)
//   look     x, y: where she looks, -1…1 each way
//   mouth    curve (+1 smile, -1 frown), open (0…1), width (0 at rest, -0.3 is 30% narrower),
//            skew (+ lifts the reader's right corner: a smirk)
//   body     y (her shoulders: - is up)
// `ears`, `brows` and `eyes` pose both sides at once.

export const CHANNELS = {
  head: ['x', 'y', 'r', 's', 'turn', 'pitch'],
  earL: ['r'],
  earR: ['r'],
  browL: ['y', 'r'],
  browR: ['y', 'r'],
  eyeL: ['lid', 'under', 'wide'],
  eyeR: ['lid', 'under', 'wide'],
  look: ['x', 'y'],
  mouth: ['curve', 'open', 'width', 'skew'],
  body: ['y']
}
const PAIRS = { ears: ['earL', 'earR'], brows: ['browL', 'browR'], eyes: ['eyeL', 'eyeR'] }

/** target → channel → its slot in a pose (a pose is one flat row of numbers). */
export const SLOTS = {}
const SLOT_TARGET = []
const SLOT_CHANNEL = []
for (const [target, channels] of Object.entries(CHANNELS)) {
  SLOTS[target] = {}
  for (const channel of channels) {
    SLOTS[target][channel] = SLOT_TARGET.length
    SLOT_TARGET.push(target)
    SLOT_CHANNEL.push(channel)
  }
}
export const POSE_SIZE = SLOT_TARGET.length

export const emptyPose = () => new Float64Array(POSE_SIZE)
export const poseValue = (pose, target, channel) => pose[SLOTS[target][channel]]

/** A pose as written → [[slot, value], …]. Throws on a target or channel that doesn't exist. */
export function compilePose(pose = {}) {
  const out = []
  for (const [key, channels] of Object.entries(pose)) {
    for (const target of PAIRS[key] ?? [key]) {
      if (!SLOTS[target]) throw new Error(`Unknown pose target "${key}"`)
      for (const [channel, value] of Object.entries(channels)) {
        const slot = SLOTS[target][channel]
        if (slot === undefined) throw new Error(`Unknown channel "${channel}" on "${key}"`)
        out.push([slot, value])
      }
    }
  }
  return out
}

/** A pose as written → a full row of slots. */
export function fullPose(pose) {
  const row = emptyPose()
  for (const [slot, value] of compilePose(pose)) row[slot] += value
  return row
}

// SPRINGS. A mood is where each part is headed; a spring takes it there. The eyes get there first, the
// brows and ears follow with a little overshoot, the head comes last, so a change of mood reads as a
// reaction and not a cross-fade.
function springFor(target, channel) {
  if (target.startsWith('eye') || target === 'look') return [520, 1]
  if (target.startsWith('brow')) return [320, 0.55]
  if (target.startsWith('ear')) return [240, 0.42]
  if (target === 'mouth') return channel === 'open' ? [420, 0.8] : [300, 0.7]
  return [120, 0.72]
}
const STIFFNESS = new Float64Array(POSE_SIZE)
const DAMPING = new Float64Array(POSE_SIZE)
const DAMPING_CALM = new Float64Array(POSE_SIZE)
for (let slot = 0; slot < POSE_SIZE; slot++) {
  const [stiffness, damping] = springFor(SLOT_TARGET[slot], SLOT_CHANNEL[slot])
  STIFFNESS[slot] = stiffness
  DAMPING[slot] = 2 * damping * Math.sqrt(stiffness)
  DAMPING_CALM[slot] = 2 * Math.sqrt(stiffness)
}

/**
 * Moves `position` toward `target` on the springs, for dt ms. `calm` (reduced motion) never overshoots.
 * @returns {boolean} whether anything is still moving
 */
export function stepSprings(position, velocity, target, dt, calm = false) {
  const damping = calm ? DAMPING_CALM : DAMPING
  const steps = Math.max(1, Math.ceil(dt / 8))
  const h = dt / steps / 1000
  let moving = false
  for (let slot = 0; slot < POSE_SIZE; slot++) {
    let x = position[slot]
    let v = velocity[slot]
    const goal = target[slot]
    if (x === goal && v === 0) continue
    for (let step = 0; step < steps; step++) {
      v += (STIFFNESS[slot] * (goal - x) - damping[slot] * v) * h
      x += v * h
    }
    if (Math.abs(goal - x) < 0.0015 && Math.abs(v) < 0.015) {
      x = goal
      v = 0
    } else moving = true
    position[slot] = x
    velocity[slot] = v
  }
  return moving
}

const TAU = 2 * Math.PI
const clamp01 = (p) => Math.min(1, Math.max(0, p))
const smooth = (p) => p * p * (3 - 2 * p)

/**
 * A made-up voice, for when nobody feeds a real one: how loud she is at time t (ms), 0…1. Syllables of
 * uneven length and stress, in phrases with pauses, from waves that never line up.
 */
export function speech(t) {
  const syllable = Math.max(
    0,
    Math.sin((TAU * t) / 190 + 1.9 * Math.sin((TAU * t) / 1130) + 0.8 * Math.sin((TAU * t) / 467))
  )
  const stress = 0.62 + 0.38 * Math.sin((TAU * t) / 730 + 2 * Math.sin((TAU * t) / 2900))
  const phrase = Math.sin((TAU * t) / 2700 + 1.2 * Math.sin((TAU * t) / 6100)) + 0.5
  return syllable * stress * smooth(clamp01((phrase + 0.25) / 0.35))
}

/** How a one-off arrives at a key: progress 0–1 between two keys → how far along. */
export const EASES = {
  smooth,
  linear: (p) => p,
  in: (p) => p * p,
  out: (p) => 1 - (1 - p) ** 3,
  back: (p) => (p <= 0 ? 0 : 1 + 2.70158 * (p - 1) ** 3 + 1.70158 * (p - 1) ** 2)
}

/**
 * Compiles a one-off ({ duration, keys: [[0–1, pose, ease], …] }) into a track per slot it moves.
 * `flip` plays it mirrored (the other ear, the other way).
 */
export function compileOneOff(def, flip = false) {
  const tracks = new Map()
  def.keys.forEach(([, pose], k) => {
    for (let [slot, value] of compilePose(pose)) {
      if (flip) {
        const target = SLOT_TARGET[slot]
        const channel = SLOT_CHANNEL[slot]
        const other = target.endsWith('L')
          ? `${target.slice(0, -1)}R`
          : target.endsWith('R')
            ? `${target.slice(0, -1)}L`
            : target
        slot = SLOTS[other][channel]
        if (['x', 'turn', 'skew'].includes(channel) || (target === 'head' && channel === 'r')) value = -value
      }
      if (!tracks.has(slot)) tracks.set(slot, { slot, values: new Float64Array(def.keys.length) })
      tracks.get(slot).values[k] += value
    }
  })
  return {
    def,
    times: def.keys.map(([at]) => at),
    eases: def.keys.map(([, , ease]) => EASES[ease ?? 'smooth']),
    tracks: [...tracks.values()]
  }
}

/** Adds a compiled one-off's pose at progress p (0–1) into `pose`, times `weight`. */
export function addOneOff(pose, compiled, p, weight = 1) {
  const { times, eases, tracks } = compiled
  const last = times.length - 1
  let i = 0
  while (i < last - 1 && p >= times[i + 1]) i++
  const mix = p >= 1 ? 1 : eases[i + 1](clamp01((p - times[i]) / (times[i + 1] - times[i] || 1)))
  for (const track of tracks) {
    const value = p >= 1 ? track.values[last] : track.values[i] + (track.values[i + 1] - track.values[i]) * mix
    pose[track.slot] += value * weight
  }
}

/**
 * The outline of a mouth, around (0, 0): a lip line that curves into a smile or a frown, opens, narrows
 * and lifts at one corner. Closed, its upper and lower edges are the same line.
 * @param {number} half half its width at rest (an animal's own)
 * @param {number} curve +1 smile … -1 frown
 * @param {number} open 0…1
 * @param {number} width 0 at rest; -0.3 is 30% narrower
 * @param {number} skew + lifts the reader's right corner
 */
export function mouthPath(half, curve, open, width = 0, skew = 0) {
  const w = half * Math.max(0.3, 1 + width)
  const lift = -curve * half * 0.36
  const left = lift + skew * half * 0.16
  const right = lift - skew * half * 0.34
  const upper = curve * half * 0.62 - open * half * 0.12
  const lower = curve * half * 0.62 + open * half * 1.9
  const n = (v) => Math.round(v * 100) / 100
  return `M${n(-w)},${n(left)} Q0,${n(upper)} ${n(w)},${n(right)} Q0,${n(lower)} ${n(-w)},${n(left)} Z`
}
