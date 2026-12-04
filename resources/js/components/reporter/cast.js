// Helpers for whoever wires reporters up: a stable look from a name, and dressing a reporter for a story.
// Nothing here draws; it only makes option objects for ReporterFace.

import { ANIMALS, ANIMAL_NAMES } from './animals'
import { OUTFITS } from './wardrobe'

/** A small, stable hash of a string. */
function hash(text) {
  let h = 2166136261
  for (let i = 0; i < text.length; i++) h = Math.imul(h ^ text.charCodeAt(i), 16777619)
  return h >>> 0
}

/** What a reporter wears by default on each desk. Anything not listed gets a sweater. */
export const DESK_OUTFITS = {
  finance: { outfit: 'suit' },
  markets: { outfit: 'suit' },
  politics: { outfit: 'suit', accent: '#39507a' },
  world: { outfit: 'blazer' },
  business: { outfit: 'blazer' },
  science: { outfit: 'labcoat', extras: ['glasses'] },
  health: { outfit: 'labcoat' },
  tech: { outfit: 'hoodie' },
  culture: { outfit: 'hoodie', outfitColor: '#b5562f' },
  sport: { outfit: 'jersey', hat: 'cap' },
  weather: { outfit: 'sweater' }
}

/**
 * A look for a reporter nobody has dressed yet: the same name always gets the same animal. Use it to
 * fill in a new reporter's avatar; what an editor then chooses in the admin screen replaces it.
 * @param {string} name the reporter's name (or any stable id)
 * @param {string} [desk] a key of DESK_OUTFITS
 * @returns {{ animal, variant, outfit, outfitColor?, accent?, hat?, extras }}
 */
export function lookFor(name, desk) {
  const seed = hash(name.trim().toLowerCase())
  const animal = ANIMAL_NAMES[seed % ANIMAL_NAMES.length]
  const variants = [null, ...Object.keys(ANIMALS[animal].variants ?? {})]
  return {
    animal,
    variant: variants[(seed >>> 8) % variants.length],
    outfit: 'sweater',
    extras: [],
    ...DESK_OUTFITS[desk]
  }
}

/**
 * What a story's conditions put on a reporter, over her usual look. Each rule: a tag the story might
 * carry → the options it changes. Earlier rules win where two would set the same thing. Add rules freely.
 *
 * Deliberately absent: a helmet, or anything else that dresses her for a war or a disaster. On those
 * stories the Grave mood does the work; a costume would make light of them.
 */
export const STORY_RULES = [
  { tag: 'live', set: { extras: ['headset'] }, why: 'Live and breaking coverage: she is on air' },
  { tag: 'rain', set: { outfit: 'raincoat', hat: null }, why: 'Rain, storms and floods in the forecast or the story' },
  { tag: 'cold', set: { outfit: 'winter', hat: 'beanie' }, why: 'Cold snaps and snow' },
  { tag: 'formal', set: { outfit: 'bowtie' }, why: 'Awards, galas, state occasions' },
  { tag: 'industry', set: { hat: 'hardhat' }, why: 'Construction, infrastructure, factories' },
  { tag: 'field', set: { outfit: 'vest', hat: null }, why: 'Reporting from the scene' }
]

/**
 * Dresses a reporter for a story.
 * @param {object} look her usual look (from the admin screen, or lookFor)
 * @param {string[]} tags what the story carries: 'live', 'rain', 'cold', 'formal', 'industry', 'field'
 * @returns {object} the look to draw for this story (her own look is left as it was)
 */
export function dressFor(look, tags = []) {
  const out = { ...look, extras: [...(look.extras ?? [])] }
  const taken = new Set()
  for (const rule of STORY_RULES) {
    if (!tags.includes(rule.tag)) continue
    for (const [key, value] of Object.entries(rule.set)) {
      if (key === 'extras') {
        for (const extra of value) if (!out.extras.includes(extra)) out.extras.push(extra)
      } else if (!taken.has(key)) {
        taken.add(key)
        out[key] = value
        // A borrowed outfit comes in its own colors, not the ones chosen for her usual clothes.
        if (key === 'outfit' && value in OUTFITS) out.outfitColor = out.accent = null
        if (key === 'hat') out.hatColor = null
      }
    }
  }
  return out
}
