// The cast: each animal's head, as art. Everything below the neck (clothes) and everything that moves
// (moods) is shared; an animal only says what its head looks like and where its features sit.
//
// Coordinates: the head's center is (0, 0), +x is the reader's right, +y is down, and a head is about 96
// wide. Shoulders start near y = 60. Each animal has:
//   label
//   palette    its colors: coat, light (muzzle, belly), dark (shadowed fur), inner (inside the ears),
//              nose, brow, and where they aren't the usual: neck (when it isn't the coat), iris and rim
//              (a colored eye and its edge), lash (the line of a shut eye), mouth (the line of her
//              lips). An animal may add colors of its own (a mane, a tusk). `variants` are other
//              palettes for the same head (a polar bear is a bear).
//   ears       { pivot: [x, y] of the reader's-right ear's root (the other mirrors it), range: how many
//              degrees it turns per unit of a mood's ear pose, draw(p, c, k) } with k = -1 or 1 for the
//              side. null: no ears.
//   back       (p, c) → what sits behind the head and doesn't move on its own (antlers)
//   skull      (p, c) → the head's shape and the markings on it
//   mask       (p, c) → markings that belong to the face and turn with it, under the eyes (a panda's
//              patches, an owl's discs)
//   snout      (p, c) → the muzzle and nose, which sit forward and lead when the head turns
//   over       (p, c) → what's drawn over the mouth (a trunk, front teeth, an upper beak)
//   eyes       { x, y: the reader's-right eye; r: its size; kind: 'dot' (a dark eye with a glint),
//              'sclera' (a white eye with a pupil) or 'iris' (a colored eye, rimmed, with a pupil);
//              pupil: its size as a share of the eye (0.5 unless given); shape: 'slit' (a cat) or
//              'bar' (an octopus) for a pupil that isn't round }
//   brows      { y, half: half a brow's length, weight: its thickness, rest: { y, r } it sits at
//              before any mood (an eagle's brow is stern at rest), wedge: true for a tapered brow }
//   mouth      { kind: 'lips', y, half: half its width, depth: how far it opens } or
//              { kind: 'beak', hinge: [x, y], swing: degrees the lower beak turns as it opens, fall:
//              how far it drops (3 unless given; a flat bill drops and doesn't turn), lower(p, c) }
//   drop       how far the head sits down into the collar, if not the usual amount
//   top, cheek where the top of the head is (y) and how far out it reaches at ear height (x): hats
//              and the headset are fitted to these
//   hat        how headwear sits: { y: shift, s: scale, behind: true puts it behind the head (a frog's
//              eyes are on top), earsOver: true draws the ears over it, backOver: the antlers over it }
//   headset    how a headset sits, if not the usual way: { behind: true puts its band behind the head
//              (a frog's eyes are where the band would cross), top: where the band arcs over }
// p is a Painter (paint.js); c is the palette.
//
// The first six are here; the rest are in animals/, by group, built from the shared shapes in
// animals/kit.js. ANIMALS at the bottom of this file is the whole cast, in the order a picker shows it.

import { BIRDS } from './animals/birds'
import { BOLD } from './animals/bold'
import { FAMILIAR } from './animals/familiar'
import { RARE } from './animals/rare'
import { UNCOMMON } from './animals/uncommon'
import { REGIONAL } from './animals/regional'

const FIRST = {
  bear: {
    label: 'Bear',
    palette: { coat: '#a06c44', light: '#eed3ab', dark: '#754a2a', inner: '#e0b58c', nose: '#2f2530', brow: '#5a3820' },
    variants: {
      polar: {
        label: 'Polar bear',
        palette: {
          coat: '#f3f5f9',
          light: '#ffffff',
          dark: '#cfd6e2',
          inner: '#dfe4ec',
          nose: '#2f2530',
          brow: '#9aa3b3'
        }
      }
    },
    ears: {
      pivot: [30, -30],
      range: 1,
      draw: (p, c, k) => p.circle(k * 37, -38, 17, c.coat) + p.circle(k * 37, -37, 9.5, c.inner)
    },
    skull: (p, c) =>
      p.path('M0,-46 C30,-46 50,-30 50,-2 C50,28 30,44 0,44 C-30,44 -50,28 -50,-2 C-50,-30 -30,-46 0,-46 Z', c.coat),
    snout: (p, c) =>
      p.ellipse(0, 17, 23, 17.5, c.light) +
      p.path('M-8.5,4.5 Q0,0.5 8.5,4.5 Q8.5,11 0,14 Q-8.5,11 -8.5,4.5 Z', c.nose) +
      p.flat('ellipse cx="-2.6" cy="5.4" rx="2.6" ry="1.4"', '#ffffff', 'opacity="0.35"') +
      p.line('M0,14 L0,19', c.nose, 2.4),
    eyes: { x: 19, y: -9, r: 5, kind: 'dot' },
    brows: { y: -21, half: 7.5, weight: 3.8 },
    mouth: { kind: 'lips', y: 21.5, half: 8.5, depth: 1 },
    top: -46,
    cheek: 50,
    hat: { y: 0, s: 1, earsOver: true }
  },

  rabbit: {
    label: 'Rabbit',
    palette: { coat: '#f3efe9', light: '#ffffff', dark: '#d3cabd', inner: '#f5b8c6', nose: '#e8879b', brow: '#a79b8e' },
    variants: {
      grey: {
        label: 'Grey rabbit',
        palette: {
          coat: '#aeb1bb',
          light: '#e9ebf0',
          dark: '#8a8e9b',
          inner: '#f5b8c6',
          nose: '#e8879b',
          brow: '#6b6f7c'
        }
      },
      brown: {
        label: 'Brown rabbit',
        palette: {
          coat: '#b98c62',
          light: '#f1ddc2',
          dark: '#94694a',
          inner: '#f2b6ad',
          nose: '#d97a84',
          brow: '#6f4a30'
        }
      }
    },
    ears: {
      pivot: [18, -36],
      range: 1.6,
      draw: (p, c, k) =>
        `<g transform="rotate(${k * 7} ${k * 18} -36)">` +
        p.ellipse(k * 19, -72, 12.5, 37, c.coat) +
        p.ellipse(k * 19, -72, 6, 27, c.inner) +
        '</g>'
    },
    skull: (p, c) =>
      p.path('M0,-44 C28,-44 46,-28 46,0 C46,28 28,44 0,44 C-28,44 -46,28 -46,0 C-46,-28 -28,-44 0,-44 Z', c.coat) +
      p.both((k) => p.flat(`ellipse cx="${k * 30}" cy="9" rx="9" ry="6"`, c.inner, 'opacity="0.5"')),
    snout: (p, c) =>
      p.circle(-9.5, 19, 13, c.light) +
      p.circle(9.5, 19, 13, c.light) +
      p.path('M-5.5,8.5 Q0,6 5.5,8.5 Q4,13.5 0,14.5 Q-4,13.5 -5.5,8.5 Z', c.nose) +
      p.line('M0,14.5 L0,19', c.brow, 2.2),
    over: (p) =>
      p.flat('rect x="-4.6" y="21" width="9.2" height="7.6" rx="2.2"', '#ffffff') +
      p.line('M0,21.6 L0,28', '#d9d3ca', 1.2),
    eyes: { x: 18, y: -8, r: 5.2, kind: 'dot' },
    brows: { y: -20, half: 7, weight: 3.4 },
    mouth: { kind: 'lips', y: 20.5, half: 7.5, depth: 0.9 },
    top: -44,
    cheek: 46,
    hat: { y: 1, s: 0.96, earsOver: true }
  },

  frog: {
    label: 'Frog',
    palette: { coat: '#6cc25a', light: '#cbeeb2', dark: '#439640', inner: '#f58aa2', nose: '#2f6f33', brow: '#35803a' },
    variants: {
      tree: {
        label: 'Tree frog',
        palette: {
          coat: '#3fb7a1',
          light: '#c9f0e2',
          dark: '#2a8a79',
          inner: '#ff9d6b',
          nose: '#1f6659',
          brow: '#22756a'
        }
      }
    },
    ears: null,
    skull: (p, c) =>
      p.circle(-24, -30, 20, c.coat) +
      p.circle(24, -30, 20, c.coat) +
      p.path('M0,-30 C34,-30 54,-14 54,8 C54,32 32,44 0,44 C-32,44 -54,32 -54,8 C-54,-14 -34,-30 0,-30 Z', c.coat) +
      p.ellipse(0, 29, 35, 12.5, c.light) +
      p.flat('circle cx="-38" cy="-2" r="4"', c.dark, 'opacity="0.45"') +
      p.flat('circle cx="40" cy="4" r="3"', c.dark, 'opacity="0.45"') +
      p.flat('circle cx="33" cy="-9" r="2.4"', c.dark, 'opacity="0.45"') +
      p.both((k) => p.flat(`ellipse cx="${k * 37}" cy="16" rx="8" ry="5"`, c.inner, 'opacity="0.45"')),
    snout: (p, c) => p.both((k) => p.flat(`ellipse cx="${k * 5}" cy="-3" rx="1.8" ry="2.4"`, c.nose)),
    eyes: { x: 24, y: -31, r: 12.5, kind: 'sclera' },
    brows: { y: -47, half: 9, weight: 3.6 },
    mouth: { kind: 'lips', y: 12, half: 24, depth: 0.5 },
    top: -34,
    cheek: 54,
    hat: { y: -6, s: 0.92, behind: true },
    headset: { behind: true, top: -50 }
  },

  eagle: {
    label: 'Eagle',
    palette: {
      coat: '#fbfaf6',
      light: '#ffffff',
      dark: '#d9d4c7',
      inner: '#f4b62e',
      nose: '#d18f1a',
      brow: '#8b8273',
      neck: '#5b4030',
      iris: '#f6c12f'
    },
    ears: {
      // Not ears: the feathers at the back of the crown, which rise and flatten the way ears would.
      pivot: [22, -38],
      range: 0.7,
      draw: (p, c, k) => p.path(`M${k * 16},-40 L${k * 28},-55 L${k * 31},-43 L${k * 41},-47 L${k * 40},-30 Z`, c.coat)
    },
    skull: (p, c) =>
      p.path(
        'M0,-46 C28,-46 46,-30 46,-4 C46,10 44,22 50,40 L35,33 L27,46 L15,36 L4,48 L-6,36 L-18,46 L-27,33 L-44,42 C-44,22 -46,10 -46,-4 C-46,-30 -28,-46 0,-46 Z',
        c.coat
      ) + p.line('M-34,16 Q-30,22 -32,28 M34,16 Q30,22 32,28 M-22,26 Q-20,30 -22,34 M22,26 Q20,30 22,34', c.dark, 2.4),
    over: (p, c) =>
      p.path('M-13,-3 C-12,-11 12,-11 13,-3 C15,9 9,20 3,28 C1,32 -5,30 -4,24 C-10,18 -15,9 -13,-3 Z', c.inner) +
      p.flat('ellipse cx="-5" cy="2" rx="2.2" ry="1.4"', c.nose) +
      p.flat('ellipse cx="5" cy="2" rx="2.2" ry="1.4"', c.nose) +
      p.flat('path d="M-9,-5 C-6,-9 6,-9 9,-5 Q0,-2 -9,-5 Z"', '#ffffff', 'opacity="0.35"'),
    eyes: { x: 21, y: -9, r: 7.2, kind: 'iris' },
    brows: { y: -19, half: 10, weight: 5, wedge: true, rest: { y: 0.5, r: 9 } },
    mouth: {
      kind: 'beak',
      hinge: [0, 10],
      swing: 16,
      lower: (p, c) => p.path('M-9,10 Q-6,24 2,26 Q8,24 9,10 Z', c.nose)
    },
    top: -46,
    cheek: 46,
    hat: { y: 0, s: 0.98 }
  },

  elephant: {
    label: 'Elephant',
    palette: { coat: '#9db0c6', light: '#b9c7d8', dark: '#7389a3', inner: '#f0c8d2', nose: '#5d7088', brow: '#55687f' },
    ears: {
      pivot: [38, -6],
      range: 0.6,
      draw: (p, c, k) =>
        p.path(
          `M${k * 34},-30 C${k * 74},-52 ${k * 100},-20 ${k * 94},10 C${k * 90},36 ${k * 62},42 ${k * 38},22 Z`,
          c.dark
        ) +
        p.path(
          `M${k * 44},-22 C${k * 70},-36 ${k * 86},-14 ${k * 82},8 C${k * 79},24 ${k * 62},28 ${k * 46},14 Z`,
          c.inner
        )
    },
    skull: (p, c) =>
      p.path(
        'M0,-48 C30,-48 46,-30 46,-4 C46,20 34,36 16,40 L-16,40 C-34,36 -46,20 -46,-4 C-46,-30 -30,-48 0,-48 Z',
        c.coat
      ) +
      p.flat('ellipse cx="-16" cy="-32" rx="15" ry="10"', '#ffffff', 'opacity="0.12"') +
      p.flat('ellipse cx="16" cy="-32" rx="15" ry="10"', '#ffffff', 'opacity="0.12"'),
    over: (p, c) =>
      p.both((k) => p.path(`M${k * 15},21 Q${k * 27},30 ${k * 17},40 Q${k * 19},31 ${k * 12},24 Z`, '#fffaf0')) +
      p.path(
        'M-13,-4 C-15,20 -13,40 -8,52 C-4,62 8,64 16,58 C22,54 22,46 16,44 C12,46 8,46 8,40 C10,26 13,12 13,-4 Z',
        c.coat
      ) +
      p.line('M-10,14 Q0,18 10,14 M-10,25 Q0,29 9,25 M-9,36 Q-1,40 7,36', c.nose, 1.8, 'opacity="0.55"'),
    eyes: { x: 23, y: -10, r: 4.8, kind: 'dot' },
    brows: { y: -22, half: 7, weight: 3.6 },
    mouth: { kind: 'lips', y: 30, half: 19, depth: 0.55 },
    top: -48,
    cheek: 46,
    hat: { y: 0, s: 0.98 }
  },

  moose: {
    label: 'Moose',
    palette: {
      coat: '#7d5a43',
      light: '#a98466',
      dark: '#573b2b',
      inner: '#c99d84',
      nose: '#3a2a24',
      brow: '#3f2a1e',
      antler: '#dcc7a2'
    },
    back: (p, c) =>
      p.both((k) =>
        p.path(
          `M${k * 16},-38 C${k * 20},-52 ${k * 30},-56 ${k * 44},-56 C${k * 58},-56 ${k * 70},-64 ${k * 78},-82 C${k * 72},-76 ${k * 66},-74 ${k * 61},-74 C${k * 63},-80 ${k * 63},-88 ${k * 58},-96 C${k * 56},-86 ${k * 53},-80 ${k * 48},-77 C${k * 48},-84 ${k * 46},-90 ${k * 40},-96 C${k * 40},-86 ${k * 38},-80 ${k * 34},-76 C${k * 32},-80 ${k * 30},-84 ${k * 25},-87 C${k * 27},-74 ${k * 26},-62 ${k * 10},-44 Z`,
          c.antler
        )
      ),
    ears: {
      pivot: [36, -24],
      range: 1.2,
      draw: (p, c, k) =>
        p.path(
          `M${k * 32},-30 C${k * 50},-42 ${k * 66},-36 ${k * 72},-24 C${k * 62},-14 ${k * 46},-14 ${k * 34},-18 Z`,
          c.dark
        ) +
        p.path(
          `M${k * 40},-28 C${k * 52},-34 ${k * 60},-31 ${k * 64},-25 C${k * 57},-20 ${k * 48},-20 ${k * 40},-22 Z`,
          c.inner
        )
    },
    skull: (p, c) =>
      p.path(
        'M0,-46 C24,-46 40,-32 40,-10 C40,2 36,10 34,18 C40,24 42,32 40,40 C36,54 20,60 0,60 C-20,60 -36,54 -40,40 C-42,32 -40,24 -34,18 C-36,10 -40,2 -40,-10 C-40,-32 -24,-46 0,-46 Z',
        c.coat
      ),
    snout: (p, c) =>
      p.ellipse(0, 38, 31, 21, c.light) +
      p.both((k) =>
        p.flat(`ellipse cx="${k * 11}" cy="30" rx="4" ry="5.6" transform="rotate(${k * 14} ${k * 11} 30)"`, c.nose)
      ),
    eyes: { x: 21, y: -13, r: 4.8, kind: 'dot' },
    brows: { y: -25, half: 7, weight: 3.6 },
    mouth: { kind: 'lips', y: 46.5, half: 10, depth: 0.85 },
    drop: 0,
    top: -46,
    cheek: 40,
    hat: { y: 0, s: 0.86, backOver: true, earsOver: true }
  }
}

const { bear, rabbit, frog, elephant, moose, eagle } = FIRST
const { panda, fox, cat, dog, mouse, koala, pig } = FAMILIAR
const { lion, tiger, wolf, bull, hippo, giraffe, monkey, sheep, llama } = BOLD
const { owl, penguin, duck, parrot } = BIRDS

export const ANIMALS = {
  // familiar
  bear,
  panda,
  rabbit,
  fox,
  cat,
  dog,
  mouse,
  koala,
  frog,
  pig,
  elephant,
  // big and bold
  lion,
  tiger,
  wolf,
  bull,
  hippo,
  moose,
  giraffe,
  monkey,
  sheep,
  llama,
  // birds
  owl,
  eagle,
  penguin,
  duck,
  parrot,
  // less common
  ...UNCOMMON,
  ...RARE,
  ...REGIONAL
}

export const ANIMAL_NAMES = Object.keys(ANIMALS)

/** An animal's palette, with a variant's colors over it if one is named. */
export function paletteOf(animal, variant) {
  const base = ANIMALS[animal]
  return { ...base.palette, ...(variant ? base.variants?.[variant]?.palette : null) }
}
