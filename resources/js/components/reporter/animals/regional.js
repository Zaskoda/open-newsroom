// Regional: animals native to the places the news comes from. See ../animals.js for what each field means.

import { blush, nose, nostrils, pointEar, round, roundEar, sideEar, sym, tufts, whiskers } from './kit'
import { shade } from '../paint'

/** A long face: narrow at the eyes, pinched, then a heavy muzzle. `w` is its half-width at the eyes. */
const longFace = (w, bottom = 56) =>
  sym(-45, [
    [w * 0.58, -45, w, -32, w, -10],
    [w, 3, w - 5, 10, w - 7, 17],
    [w - 1, 24, w, 33, w - 4, bottom - 15],
    [w - 9, bottom - 3, 16, bottom, 0, bottom]
  ])

/** A rosette: a broken dark ring with a darker heart, the way a jaguar's coat is marked. */
const rosette = (p, x, y, r, ring, heart) =>
  p.flat(`circle cx="${x}" cy="${y}" r="${r}"`, heart, 'opacity="0.55"') +
  p.flat(
    `circle cx="${x}" cy="${y}" r="${r}"`,
    'none',
    `stroke="${ring}" stroke-width="${r * 0.62}" stroke-dasharray="${r * 1.5} ${r * 0.75}" stroke-linecap="round"`
  )

/** Dots where the whiskers root. */
const pips = (p, color, y = 15) =>
  p.flat(
    `path d="M-13,${y} h0.1 M-16,${y + 5} h0.1 M-10,${y + 6} h0.1 M13,${y} h0.1 M16,${y + 5} h0.1 M10,${y + 6} h0.1"`,
    'none',
    `stroke="${color}" stroke-width="2.4" stroke-linecap="round"`
  )

export const REGIONAL = {
  // --- Mexico and Central America ---------------------------------------------------------------------------------------

  jaguar: {
    label: 'Jaguar',
    palette: {
      coat: '#e9b24c',
      light: '#fff3dc',
      dark: '#c2852a',
      inner: '#f6dcb8',
      nose: '#b8605a',
      brow: '#3a2a22',
      spot: '#3a2a22',
      heart: '#b8742a',
      iris: '#c8d657',
      rim: '#3a2a22'
    },
    variants: {
      black: {
        label: 'Black jaguar',
        palette: {
          coat: '#4a4450',
          light: '#6b6472',
          dark: '#322e38',
          inner: '#7a7083',
          nose: '#8a6f78',
          brow: '#a9a3b3',
          spot: '#26232b',
          heart: '#322e38',
          iris: '#e8c84a',
          rim: '#1f1d24',
          mouth: '#26232b'
        }
      }
    },
    ears: {
      pivot: [30, -32],
      range: 1,
      draw: (p, c, k) => roundEar(p, k, 37, -37, 13.5, c.spot, c.inner, 7.5)
    },
    // A heavy, square head: wider at the jaw than a tiger's.
    skull: (p, c) =>
      p.path(
        sym(-45, [
          [28, -45, 48, -34, 50, -10],
          [52, 10, 50, 30, 36, 40],
          [26, 46, 12, 46, 0, 46]
        ]),
        c.coat
      ) +
      p.both((k) => p.flat(`ellipse cx="${k * 31}" cy="20" rx="15" ry="16"`, c.light, 'opacity="0.85"')) +
      rosette(p, -30, -27, 5.2, c.spot, c.heart) +
      rosette(p, 31, -26, 5.2, c.spot, c.heart) +
      rosette(p, -41, -6, 4.6, c.spot, c.heart) +
      rosette(p, 42, -5, 4.6, c.spot, c.heart) +
      rosette(p, -42, 12, 4, c.spot, c.heart) +
      rosette(p, 43, 13, 4, c.spot, c.heart) +
      p.flat(
        'path d="M-12,-38 h0.1 M-4,-41 h0.1 M5,-40 h0.1 M13,-37 h0.1 M-8,-31 h0.1 M1,-33 h0.1 M9,-30 h0.1 M-36,26 h0.1 M37,27 h0.1 M-30,34 h0.1 M31,35 h0.1"',
        'none',
        `stroke="${c.spot}" stroke-width="3.6" stroke-linecap="round"`
      ),
    snout: (p, c) => p.ellipse(0, 19, 24, 17.5, c.light) + nose(p, c.nose, 5, 9, 21),
    over: (p, c) => pips(p, c.spot, 16) + whiskers(p, c.light, 18, 21, 19),
    eyes: { x: 19, y: -9, r: 5.6, kind: 'iris', pupil: 0.46 },
    brows: { y: -21.5, half: 7.5, weight: 4 },
    mouth: { kind: 'lips', y: 23, half: 9, depth: 1 },
    top: -45,
    cheek: 50,
    hat: { y: 0, s: 1, earsOver: true }
  },

  flamingo: {
    label: 'Flamingo',
    palette: {
      coat: '#f79aa8',
      light: '#fcd3d6',
      dark: '#e0707f',
      inner: '#fbe9df',
      nose: '#2f2a33',
      brow: '#b5475a',
      iris: '#fff0a6',
      rim: '#b5475a'
    },
    ears: null,
    skull: (p, c) =>
      p.path(round(45, -44, 42, -2), c.coat) +
      p.line('M-33,22 q6,-5 12,0 M21,22 q6,-5 12,0 M-26,31 q6,-5 12,0 M14,31 q6,-5 12,0', c.dark, 2.2, 'opacity="0.7"'),
    // The pale skin between eye and bill.
    mask: (p, c) => p.both((k) => p.ellipse(k * 14, -3, 11, 8, c.light)),
    // The bill: pale at the root, bent in the middle, black at the tip.
    over: (p, c) =>
      p.path('M-12,0 C-12,-10 12,-10 12,0 C13,12 12,20 9,25 L-9,25 C-12,20 -13,12 -12,0 Z', c.inner) +
      p.path('M-9,23 L9,23 C8,34 5,42 1,47 C-2,50 -6,47 -5,42 C-8,36 -9,30 -9,23 Z', c.nose) +
      p.flat('path d="M-8,-2 C-6,-7 6,-7 8,-2 Q0,2 -8,-2 Z"', '#ffffff', 'opacity="0.45"') +
      p.flat('ellipse cx="-4" cy="6" rx="1.6" ry="1"', shade(c.dark, -0.2)) +
      p.flat('ellipse cx="4" cy="6" rx="1.6" ry="1"', shade(c.dark, -0.2)),
    eyes: { x: 20, y: -9, r: 5, kind: 'iris', pupil: 0.42 },
    brows: { y: -20.5, half: 7, weight: 3.4 },
    mouth: {
      kind: 'beak',
      hinge: [0, 14],
      swing: 10,
      fall: 4,
      lower: (p, c) => p.path('M-9,14 Q-8,36 0,44 Q7,36 9,14 Z', shade(c.nose, 0.22))
    },
    top: -44,
    cheek: 45,
    hat: { y: 0, s: 0.94 }
  },

  coati: {
    label: 'Coati',
    palette: {
      coat: '#a8623a',
      light: '#fbf1e2',
      dark: '#7a4226',
      inner: '#e9c9a6',
      nose: '#2f2530',
      brow: '#4a2a18',
      patch: '#5a3320'
    },
    // The tail, held straight up behind her like a flag, ringed dark and light.
    back: (p, c) =>
      p.path('M30,44 C40,20 46,-30 50,-78 Q57,-90 64,-78 C64,-30 60,20 52,48 Z', c.coat) +
      p.line('M51,-62 L63,-62 M49,-40 L62,-40 M47,-18 L60,-18 M44,4 L57,4 M41,24 L54,26', c.patch, 7, 'stroke-linecap="butt"'),
    ears: {
      pivot: [32, -34],
      range: 1.2,
      draw: (p, c, k) => roundEar(p, k, 34, -38, 10.5, c.dark, c.light, 6)
    },
    // Wide at the ears, then a long nose that never stops moving.
    skull: (p, c) =>
      p.path(
        sym(-44, [
          [24, -44, 40, -34, 41, -14],
          [41, 4, 29, 20, 19, 34],
          [14, 46, 10, 56, 0, 56]
        ]),
        c.coat
      ),
    // The dark of the face, and the white marks above, below and beside each eye.
    mask: (p, c) =>
      p.path('M-27,-13 C-19,-20 -8,-15 0,-8 C8,-15 19,-20 27,-13 C24,2 15,16 10,28 L-10,28 C-15,16 -24,2 -27,-13 Z', c.patch, 'opacity="0.9"') +
      p.both(
        (k) =>
          p.flat(`ellipse cx="${k * 19}" cy="-16.5" rx="6.5" ry="2.6" transform="rotate(${k * -8} ${k * 19} -16.5)"`, c.light) +
          p.flat(`ellipse cx="${k * 25}" cy="3" rx="5" ry="3" transform="rotate(${k * 22} ${k * 25} 3)"`, c.light)
      ),
    snout: (p, c) =>
      p.path('M-11,12 C-13,28 -14,42 -11,50 Q0,61 11,50 C14,42 13,28 11,12 Q0,5 -11,12 Z', c.light) +
      p.path('M-3.6,4 Q0,1 3.6,4 L2.6,26 Q0,29 -2.6,26 Z', c.patch, 'opacity="0.8"') +
      nose(p, c.nose, 38, 7.4),
    eyes: { x: 19, y: -8, r: 4.8, kind: 'dot' },
    brows: { y: -25, half: 6.5, weight: 3.4 },
    mouth: { kind: 'lips', y: 52.5, half: 5, depth: 0.7 },
    drop: 2,
    top: -44,
    cheek: 41,
    hat: { y: 0, s: 0.9, earsOver: true, backOver: true }
  },

  iguana: {
    label: 'Iguana',
    palette: {
      coat: '#7fb24a',
      light: '#d6e8a6',
      dark: '#557f2c',
      inner: '#f2a24a',
      nose: '#3f6420',
      brow: '#3f6420',
      mouth: '#3f6420',
      iris: '#f2a13a',
      rim: '#3f6420'
    },
    variants: {
      blue: {
        label: 'Blue iguana',
        palette: {
          coat: '#5aa6c4',
          light: '#cfe7ef',
          dark: '#357c9c',
          inner: '#f2c94a',
          nose: '#23586f',
          brow: '#23586f',
          mouth: '#23586f',
          rim: '#23586f'
        }
      }
    },
    ears: null,
    // The spines along the crest, and the dewlap under the chin.
    back: (p, c) =>
      p.path('M-26,-30 L-22,-58 L-14,-40 L-9,-66 L-2,-42 L4,-70 L10,-42 L16,-62 L21,-38 L27,-52 L30,-28 Z', c.dark) +
      p.path('M-24,26 C-22,52 -8,62 0,62 C8,62 22,52 24,26 Z', c.inner),
    skull: (p, c) =>
      p.path(
        sym(-40, [
          [26, -40, 46, -30, 50, -8],
          [54, 12, 40, 40, 0, 42]
        ]),
        c.coat
      ) +
      p.ellipse(0, 32, 30, 9, c.light) +
      // The big round scale on each cheek.
      p.both((k) => p.circle(k * 37, 15, 8.5, c.light) + p.flat(`circle cx="${k * 37}" cy="15" r="4"`, c.dark, 'opacity="0.35"')) +
      p.flat(
        'path d="M-12,-30 h0.1 M-3,-33 h0.1 M7,-31 h0.1 M-18,-22 h0.1 M14,-23 h0.1 M-43,-6 h0.1 M44,-5 h0.1"',
        'none',
        `stroke="${c.dark}" stroke-width="3.4" stroke-linecap="round" opacity="0.7"`
      ),
    snout: (p, c) => nostrils(p, c.nose, 7, 5, 1.5, 2.1),
    eyes: { x: 24, y: -9, r: 6.6, kind: 'iris', pupil: 0.5 },
    brows: { y: -22.5, half: 8, weight: 3.8 },
    mouth: { kind: 'lips', y: 20, half: 23, depth: 0.42 },
    top: -40,
    cheek: 50,
    hat: { y: 2, s: 1.02 }
  },

  toucan: {
    label: 'Toucan',
    palette: {
      coat: '#2f2c38',
      light: '#fff3c9',
      dark: '#1f1d26',
      inner: '#3fb0d9',
      nose: '#f59a1c',
      brow: '#8d889c',
      lash: '#fff3c9',
      band: '#b7d63c',
      tip: '#d8402c'
    },
    ears: null,
    skull: (p, c) => p.path(round(47, -45, 43, -2), c.coat),
    // The pale bib, and the ring of bare blue skin round each eye.
    mask: (p, c) =>
      p.path('M-44,6 C-34,-2 -18,0 0,10 C18,0 34,-2 44,6 C42,30 24,43 0,43 C-24,43 -42,30 -44,6 Z', c.light) +
      p.both((k) => p.circle(k * 20, -9, 11, c.inner)),
    // The bill: as long as the head, green at the root, red at the tip.
    over: (p, c) =>
      p.path('M-15,-2 C-15,-15 15,-15 15,-2 C17,18 13,36 5,48 C2,53 -4,53 -6,47 C-13,34 -17,16 -15,-2 Z', c.nose) +
      p.path('M-15,-2 C-15,-15 15,-15 15,-2 C15.5,3 15.6,6 15.4,9 Q0,3 -15.4,9 C-15.6,6 -15.5,3 -15,-2 Z', c.band) +
      p.path('M10.5,38 C9,42 7,45 5,48 C2,53 -4,53 -6,47 C-8,44 -9.5,41 -11,38 Q0,34 10.5,38 Z', c.tip) +
      p.flat('path d="M-10,-4 C-8,-10 8,-10 10,-4 Q0,-1 -10,-4 Z"', '#ffffff', 'opacity="0.4"'),
    eyes: { x: 20, y: -9, r: 5, kind: 'dot' },
    brows: { y: -24, half: 7.5, weight: 3.6 },
    mouth: {
      kind: 'beak',
      hinge: [0, 12],
      swing: 9,
      fall: 4,
      lower: (p, c) => p.path('M-12,12 C-12,30 -7,46 0,54 C6,46 12,30 12,12 Z', shade(c.nose, -0.22))
    },
    top: -45,
    cheek: 47,
    hat: { y: 0, s: 0.97 }
  },

  pelican: {
    label: 'Pelican',
    palette: {
      coat: '#f6f3ec',
      light: '#ffffff',
      dark: '#cfc9bb',
      inner: '#f7d58a',
      nose: '#f2c15a',
      brow: '#8f8776',
      pouch: '#f29a3c',
      crest: '#e9dcae',
      neck: '#8a6248'
    },
    variants: {
      brown: {
        label: 'Brown pelican',
        palette: {
          coat: '#f3e7b8',
          light: '#fbf4d6',
          dark: '#cdbb7c',
          inner: '#e9cf8a',
          nose: '#b9b3a6',
          brow: '#7a6a3c',
          pouch: '#6f6a66',
          crest: '#f6ecc0',
          neck: '#6f4a34'
        }
      }
    },
    ears: null,
    // The wisp of a crest at the back of the head.
    back: (p, c) => p.path('M-14,-38 Q-10,-62 2,-56 Q6,-70 16,-58 Q22,-50 18,-36 Z', c.crest),
    skull: (p, c) => p.path(round(45, -44, 42, -2), c.coat),
    // Bare yellow skin from the eye to the bill.
    mask: (p, c) => p.both((k) => p.ellipse(k * 15, -5, 12, 8.5, c.inner)),
    // The upper bill: long, flat, with a hook at the end. The pouch hangs from the lower one.
    over: (p, c) =>
      p.path('M-10,0 C-10,-9 10,-9 10,0 L6.5,50 Q5,57 0,58 Q-5,57 -6.5,50 Z', c.nose) +
      p.path('M-5.6,50 Q-4,57 0,58 Q4,57 5.6,50 Q0,47 -5.6,50 Z', shade(c.pouch, -0.1)) +
      p.line('M0,2 L0,48', shade(c.nose, -0.22), 1.8, 'opacity="0.7"') +
      p.flat('path d="M-7,-2 C-5,-7 5,-7 7,-2 Q0,1 -7,-2 Z"', '#ffffff', 'opacity="0.45"'),
    eyes: { x: 19, y: -9, r: 4.8, kind: 'dot' },
    brows: { y: -21, half: 7, weight: 3.4 },
    mouth: {
      kind: 'beak',
      hinge: [9, 12],
      swing: 0,
      fall: 7,
      lower: (p, c) => p.path('M-10,8 C-24,22 -20,50 0,58 C20,50 24,22 10,8 Z', c.pouch)
    },
    top: -44,
    cheek: 45,
    hat: { y: 0, s: 0.94 }
  },

  manatee: {
    label: 'Manatee',
    palette: {
      coat: '#93a0ad',
      light: '#b9c3cd',
      dark: '#6f7c8a',
      inner: '#f1b8c2',
      nose: '#55616e',
      brow: '#55616e',
      mouth: '#55616e'
    },
    ears: null,
    // A small head on a great neck: narrow at the brow, all muzzle below.
    skull: (p, c) =>
      p.path(
        sym(-44, [
          [22, -44, 38, -36, 40, -16],
          [42, 2, 56, 10, 56, 28],
          [56, 46, 30, 54, 0, 54]
        ]),
        c.coat
      ) +
      p.line('M-14,-33 Q0,-37 14,-33 M-10,-27 Q0,-30 10,-27', c.dark, 2, 'opacity="0.5"') +
      blush(p, c.inner, 40, 14, 7, 4.5),
    // The two great pads of the upper lip, bristled.
    snout: (p, c) =>
      p.circle(-17, 27, 21, c.light) +
      p.circle(17, 27, 21, c.light) +
      p.both((k) => p.flat(`ellipse cx="${k * 7}" cy="7" rx="4" ry="1.9" transform="rotate(${k * 22} ${k * 7} 7)"`, c.nose)) +
      p.flat(
        'path d="M-27,22 h0.1 M-19,26 h0.1 M-28,31 h0.1 M-18,35 h0.1 M-10,29 h0.1 M27,22 h0.1 M19,26 h0.1 M28,31 h0.1 M18,35 h0.1 M10,29 h0.1"',
        'none',
        `stroke="${c.dark}" stroke-width="2.4" stroke-linecap="round"`
      ),
    eyes: { x: 23, y: -15, r: 3.8, kind: 'dot' },
    brows: { y: -25.5, half: 6, weight: 3.2 },
    mouth: { kind: 'lips', y: 44, half: 7, depth: 0.8 },
    drop: 2,
    top: -44,
    cheek: 44,
    hat: { y: 0, s: 0.88 }
  },

  // --- The US West and the mountains ------------------------------------------------------------------------

  coyote: {
    label: 'Coyote',
    palette: {
      coat: '#b3a590',
      light: '#ece2cc',
      dark: '#7f725e',
      inner: '#e6d6ba',
      nose: '#2f2530',
      brow: '#4f4334',
      rust: '#a8744a',
      ear: '#9a8468',
      iris: '#e5a63a',
      rim: '#4a3320'
    },
    ears: {
      pivot: [30, -32],
      range: 1.4,
      // Ears too big for the head: the surest way to tell her from a wolf.
      draw: (p, c, k) => pointEar(p, k, c.ear, c.inner, [47, -14, 50, -84, 9, -40], 3)
    },
    // A narrow head and a thin, pointed muzzle.
    skull: (p, c) =>
      p.path(
        sym(-44, [
          [22, -44, 38, -34, 41, -13],
          [42, -4, 46, 2, 50, 6],
          [44, 16, 30, 30, 20, 40],
          [14, 48, 8, 52, 0, 52]
        ]),
        c.coat
      ) +
      p.path(
        'M-50,6 C-40,2 -22,2 -9,8 Q0,18 9,8 C22,2 40,2 50,6 C44,16 30,30 20,40 C14,48 8,52 0,52 C-8,52 -14,48 -20,40 C-30,30 -44,16 -50,6 Z',
        c.light
      ) +
      // The rust that runs from the brow down the bridge of the nose.
      p.path('M-13,-43 C-8,-48 8,-48 13,-43 C10,-28 7,-6 5,16 Q0,20 -5,16 C-7,-6 -10,-28 -13,-43 Z', c.rust, 'opacity="0.7"') +
      // Grizzled: dark-tipped hairs on the brow and cheeks.
      p.line('M-30,-30 l-3,7 M-22,-36 l-2,8 M22,-36 l2,8 M30,-30 l3,7 M-38,-14 l-3,6 M38,-14 l3,6', c.dark, 2.2, 'opacity="0.6"'),
    snout: (p, c) => p.ellipse(0, 30, 12.5, 15, c.light) + nose(p, c.nose, 15, 7, 31),
    eyes: { x: 18, y: -10, r: 4.8, kind: 'iris', pupil: 0.5 },
    brows: { y: -21, half: 7.5, weight: 3.6 },
    mouth: { kind: 'lips', y: 34.5, half: 7, depth: 0.9 },
    top: -44,
    cheek: 44,
    hat: { y: 0, s: 0.92, earsOver: true }
  },

  bison: {
    label: 'Bison',
    palette: {
      coat: '#7a5238',
      light: '#96705a',
      dark: '#4a2f22',
      inner: '#b98a72',
      nose: '#2f2220',
      brow: '#c9a98a',
      wool: '#4a2f22',
      horn: '#b8ada0',
      lash: '#c9a98a',
      mouth: '#2f2220'
    },
    // The great woolly hump of the head, the short horns that hook up out of it, and the beard.
    back: (p, c) =>
      p.path('M-20,48 C-20,72 -8,90 0,92 C8,90 20,72 20,48 Z', c.wool) +
      p.path('M-54,-6 C-60,-40 -34,-60 0,-60 C34,-60 60,-40 54,-6 C40,6 -40,6 -54,-6 Z', c.wool) +
      p.both((k) =>
        p.path(
          `M${k * 44},-22 C${k * 62},-18 ${k * 76},-34 ${k * 66},-64 C${k * 62},-48 ${k * 54},-40 ${k * 42},-38 Z`,
          c.horn
        )
      ),
    ears: {
      pivot: [40, -12],
      range: 0.8,
      draw: (p, c, k) => sideEar(p, k, 38, -10, 22, c.wool, c.inner)
    },
    skull: (p, c) =>
      p.path(longFace(38, 56), c.coat) +
      // The wool comes down over the brow in a cap.
      p.path('M-36,-34 C-24,-50 24,-50 36,-34 C34,-24 28,-20 22,-22 C16,-16 8,-16 0,-20 C-8,-16 -16,-16 -22,-22 C-28,-20 -34,-24 -36,-34 Z', c.wool),
    snout: (p, c) => p.ellipse(0, 39, 27, 17, c.light) + p.ellipse(0, 33, 17, 9, c.nose) + nostrils(p, shade(c.nose, 0.35), 33, 9, 2.6, 3.6, 18),
    eyes: { x: 22, y: -9, r: 4.6, kind: 'dot' },
    brows: { y: -19, half: 6.5, weight: 3.6 },
    mouth: { kind: 'lips', y: 48, half: 9.5, depth: 0.7 },
    drop: 0,
    top: -52,
    cheek: 46,
    hat: { y: 4, s: 0.9 }
  },

  marmot: {
    label: 'Marmot',
    palette: {
      coat: '#8f7658',
      light: '#f1dfbc',
      dark: '#5f4a34',
      inner: '#caa27c',
      nose: '#2f2530',
      brow: '#4a3824',
      cheek: '#e0b872',
      cap: '#5f4a34'
    },
    ears: {
      pivot: [42, -22],
      range: 0.8,
      draw: (p, c, k) => roundEar(p, k, 45, -24, 8.5, c.dark, c.inner, 4.5)
    },
    // All cheek: widest below the eyes.
    skull: (p, c) =>
      p.path(
        sym(-43, [
          [26, -43, 42, -36, 45, -16],
          [48, 0, 58, 12, 56, 26],
          [54, 40, 30, 48, 0, 48]
        ]),
        c.coat
      ) +
      p.both((k) => p.ellipse(k * 36, 22, 19, 17, c.cheek)) +
      // The dark cap, and the pale bar across the bridge of the nose.
      p.path('M-24,-41 C-12,-48 12,-48 24,-41 C20,-28 10,-22 0,-22 C-10,-22 -20,-28 -24,-41 Z', c.cap, 'opacity="0.85"') +
      p.path('M-15,-3 Q0,-9 15,-3 Q0,3 -15,-3 Z', c.light),
    snout: (p, c) => p.ellipse(0, 20, 18, 14, c.light) + nose(p, c.nose, 8, 7, 21),
    over: (p, c) =>
      p.flat('rect x="-5" y="23.5" width="10" height="8.5" rx="2.2"', '#fff8e8') +
      p.line('M0,24 L0,31.5', '#d9cbb0', 1.2) +
      whiskers(p, c.dark, 18, 18, 18),
    eyes: { x: 20, y: -11, r: 4.8, kind: 'dot' },
    brows: { y: -22.5, half: 7, weight: 3.6 },
    mouth: { kind: 'lips', y: 23.5, half: 7.5, depth: 0.9 },
    top: -43,
    cheek: 47,
    hat: { y: 0, s: 0.96, earsOver: true }
  },

  bighorn: {
    label: 'Bighorn sheep',
    palette: {
      coat: '#a88664',
      light: '#f6efe2',
      dark: '#7a5c40',
      inner: '#d9b89a',
      nose: '#4a3a30',
      brow: '#5a4028',
      horn: '#c9ae82',
      ridge: '#8a6f48'
    },
    // The horns: out from the brow, back, down and round again in a full curl.
    back: (p, c) =>
      p.both((k) => {
        const curl = `M${k * 13},-40 C${k * 34},-66 ${k * 74},-54 ${k * 72},-18 C${k * 70},10 ${k * 42},16 ${k * 40},-4 C${k * 39},-14 ${k * 50},-18 ${k * 52},-9`
        return (
          p.line(curl, c.horn, 17) +
          p.line(curl, c.ridge, 17, 'stroke-dasharray="1.6 7.4" stroke-linecap="butt" opacity="0.55"') +
          p.line(curl, shade(c.horn, 0.25), 4, 'opacity="0.5" transform="translate(0 -4)"')
        )
      }),
    ears: {
      pivot: [34, -16],
      range: 0.8,
      draw: (p, c, k) => sideEar(p, k, 32, -14, 17, c.dark, c.inner)
    },
    skull: (p, c) => p.path(longFace(35, 55), c.coat) + p.both((k) => p.circle(k * 20, -11, 9.5, c.light, 'opacity="0.6"')),
    snout: (p, c) => p.ellipse(0, 38, 20, 16, c.light) + nose(p, c.nose, 29, 6.5, 41),
    eyes: { x: 20, y: -11, r: 4.8, kind: 'dot' },
    brows: { y: -23, half: 7, weight: 3.8 },
    mouth: { kind: 'lips', y: 44, half: 8, depth: 0.8 },
    drop: 0,
    top: -45,
    cheek: 35,
    hat: { y: 0, s: 0.8, backOver: true }
  },

  beaver: {
    label: 'Beaver',
    palette: {
      coat: '#7d5334',
      light: '#b08458',
      dark: '#573622',
      inner: '#3f2616',
      nose: '#2a2024',
      brow: '#3f2616',
      tooth: '#f29a2e'
    },
    ears: {
      pivot: [34, -36],
      range: 1,
      draw: (p, c, k) => roundEar(p, k, 43, -27, 8.5, c.dark, c.inner, 4.2)
    },
    skull: (p, c) =>
      p.path(
        sym(-45, [
          [28, -42, 44, -36, 46, -16],
          [48, 0, 58, 12, 56, 26],
          [54, 42, 30, 48, 0, 48]
        ]),
        c.coat
      ),
    snout: (p, c) =>
      p.ellipse(0, 20, 30, 19, c.light) +
      // A broad, flat nose.
      p.rect(-11, 3, 22, 13, 6, c.nose) +
      p.flat('ellipse cx="-4" cy="6.5" rx="4" ry="1.8"', '#ffffff', 'opacity="0.3"') +
      p.line('M0,16 L0,22', c.nose, 2.4),
    // The teeth she is known by: big, square and orange.
    over: (p, c) =>
      p.rect(-9.5, 23, 9, 16, 2.4, c.tooth) +
      p.rect(0.5, 23, 9, 16, 2.4, c.tooth) +
      whiskers(p, c.dark, 19, 22, 19),
    eyes: { x: 19, y: -13, r: 4.2, kind: 'dot' },
    brows: { y: -24, half: 7, weight: 3.8 },
    mouth: { kind: 'lips', y: 23.5, half: 9.5, depth: 0.85 },
    top: -42,
    cheek: 47,
    hat: { y: 0, s: 1, earsOver: true }
  },

  orca: {
    label: 'Orca',
    palette: {
      coat: '#2b2f3a',
      light: '#fbfaf7',
      dark: '#1c1f28',
      inner: '#f3b3c4',
      nose: '#1c1f28',
      brow: '#9aa3b5',
      lash: '#fbfaf7',
      mouth: '#1c1f28'
    },
    ears: null,
    // The tall fin, behind the head.
    back: (p, c) => p.path('M-13,-36 C-6,-64 4,-88 18,-98 C15,-76 17,-54 24,-34 Z', c.coat),
    skull: (p, c) =>
      p.path(
        sym(-45, [
          [32, -45, 52, -30, 52, 0],
          [52, 30, 32, 46, 0, 46]
        ]),
        c.coat
      ) +
      // White from the chin up to the corners of the mouth.
      p.path('M-50,14 C-34,8 -16,10 0,16 C16,10 34,8 50,14 C46,34 28,46 0,46 C-28,46 -46,34 -50,14 Z', c.light) +
      blush(p, c.inner, 36, 24, 8, 4.5),
    // The white patch above and behind each eye.
    mask: (p, c) =>
      p.both((k) => p.ellipse(k * 29, -19, 14, 7.5, c.light, `transform="rotate(${k * -24} ${k * 29} -19)"`)),
    eyes: { x: 20, y: -5, r: 4.6, kind: 'sclera', pupil: 0.6 },
    brows: { y: -30, half: 7, weight: 3.4 },
    mouth: { kind: 'lips', y: 15, half: 21, depth: 0.48 },
    top: -45,
    cheek: 52,
    hat: { y: 0, s: 1.04, backOver: true }
  },

  roadrunner: {
    label: 'Roadrunner',
    palette: {
      coat: '#e9dcc0',
      light: '#f8f1e0',
      dark: '#4f3d2c',
      inner: '#4f9fd8',
      nose: '#4a4038',
      brow: '#2f241a',
      crown: '#5a4632',
      streak: '#d9c49a',
      flame: '#f0782c',
      iris: '#f2c94a',
      rim: '#2f241a'
    },
    ears: {
      // The crest: shaggy, and up whenever anything interests her.
      pivot: [10, -40],
      range: 1.3,
      draw: (p, c, k) =>
        p.path(
          `M${k * -4},-36 L${k * 2},-80 L${k * 9},-48 L${k * 16},-86 L${k * 21},-46 L${k * 31},-72 L${k * 31},-34 Z`,
          k < 0 ? c.crown : shade(c.crown, 0.16)
        )
    },
    skull: (p, c) =>
      p.path(round(45, -44, 42, -2), c.coat) +
      // The dark crown, streaked with buff, and the streaks that run on down the throat.
      p.path('M-44,-14 C-40,-36 -24,-45 0,-45 C24,-45 40,-36 44,-14 C30,-22 12,-24 0,-18 C-12,-24 -30,-22 -44,-14 Z', c.crown) +
      p.line('M-30,-33 l-3,8 M-20,-38 l-2,9 M-10,-41 l-1,10 M0,-42 l0,10 M10,-41 l1,10 M20,-38 l2,9 M30,-33 l3,8', c.streak, 2.4) +
      p.line('M-30,18 l4,8 M-20,24 l3,8 M-10,28 l1,8 M10,28 l-1,8 M20,24 l-3,8 M30,18 l-4,8', c.crown, 2.4, 'opacity="0.7"'),
    // The bare streak behind each eye: blue, then orange.
    mask: (p, c) =>
      p.both(
        (k) =>
          p.flat(`ellipse cx="${k * 31}" cy="-7" rx="10" ry="5.4" transform="rotate(${k * 12} ${k * 31} -7)"`, c.inner) +
          p.flat(`ellipse cx="${k * 40.5}" cy="-4.5" rx="5.5" ry="4.6" transform="rotate(${k * 12} ${k * 40.5} -4.5)"`, c.flame)
      ),
    over: (p, c) =>
      p.path('M-10,2 C-10,-7 10,-7 10,2 L4,44 Q0,50 -4,44 Z', c.nose) +
      p.flat('path d="M-6.5,0 C-5,-5 5,-5 6.5,0 Q0,3 -6.5,0 Z"', '#ffffff', 'opacity="0.3"'),
    eyes: { x: 18, y: -8, r: 5.6, kind: 'iris', pupil: 0.5 },
    brows: { y: -20, half: 7, weight: 3.8, wedge: true, rest: { y: 0, r: 4 } },
    mouth: {
      kind: 'beak',
      hinge: [9, 12],
      swing: 0,
      fall: 7,
      lower: (p, c) => p.path('M-7.5,10 L0,46 L7.5,10 Z', shade(c.nose, -0.3))
    },
    top: -44,
    cheek: 45,
    hat: { y: 0, s: 0.94, earsOver: true }
  },

  // --- Cities --------------------------------------------------------------------------------------------------

  squirrel: {
    label: 'Squirrel',
    palette: {
      coat: '#c8703a',
      light: '#fff1dc',
      dark: '#96481e',
      inner: '#f1c7a6',
      nose: '#5a3324',
      brow: '#6f3614',
      tail: '#d98850'
    },
    variants: {
      grey: {
        label: 'Grey squirrel',
        palette: {
          coat: '#9a9aa2',
          light: '#f6f4ef',
          dark: '#6c6c76',
          inner: '#e6cdbb',
          nose: '#4a4048',
          brow: '#4c4c56',
          tail: '#b6b6be'
        }
      }
    },
    // The tail, curled up behind her like a question mark.
    back: (p, c) =>
      p.path('M22,44 C64,44 92,8 84,-34 C80,-62 54,-80 36,-64 C26,-54 34,-40 46,-42 C58,-26 54,2 30,18 Z', c.tail) +
      p.path('M30,40 C58,36 78,10 74,-24 C72,-44 58,-58 46,-54 C60,-40 62,-6 34,22 Z', shade(c.tail, 0.22), 'opacity="0.7"'),
    ears: {
      pivot: [28, -34],
      range: 1.3,
      // Pointed, with a tuft at the tip.
      draw: (p, c, k) =>
        pointEar(p, k, c.coat, c.inner, [44, -22, 38, -62, 14, -40], 5) +
        p.path(`M${k * 33},-56 L${k * 40},-78 L${k * 43},-57 Z`, c.dark)
    },
    skull: (p, c) =>
      p.path(
        sym(-44, [
          [26, -44, 44, -34, 46, -12],
          [50, 6, 54, 24, 40, 38],
          [28, 46, 12, 46, 0, 46]
        ]),
        c.coat
      ) +
      p.both((k) => p.ellipse(k * 30, 20, 17, 16, c.light)),
    // A pale ring round each eye.
    mask: (p, c) => p.both((k) => p.circle(k * 19, -9, 10.5, c.light, 'opacity="0.75"')),
    snout: (p, c) => p.ellipse(0, 19, 15, 13, c.light) + nose(p, c.nose, 9.5, 5.2, 19.5),
    over: (p, c) =>
      p.flat('rect x="-3.8" y="22.5" width="7.6" height="6.4" rx="1.8"', '#ffffff') +
      p.line('M0,23 L0,28.5', '#d9cbb8', 1.1) +
      whiskers(p, c.dark, 17, 15, 21),
    eyes: { x: 19, y: -9, r: 5.6, kind: 'dot' },
    brows: { y: -22, half: 7, weight: 3.4 },
    mouth: { kind: 'lips', y: 22, half: 6.5, depth: 0.9 },
    top: -44,
    cheek: 47,
    hat: { y: 0, s: 0.96, earsOver: true }
  },

  pigeon: {
    label: 'Pigeon',
    palette: {
      coat: '#8d9ab0',
      light: '#c5cedb',
      dark: '#667388',
      inner: '#5fb394',
      nose: '#4a4654',
      brow: '#4a5468',
      sheen: '#8a6fc0',
      cere: '#f6f4ef',
      iris: '#f08a2c',
      rim: '#4a5468',
      neck: '#6a9f94'
    },
    variants: {
      white: {
        label: 'Dove',
        palette: {
          coat: '#f5f3ee',
          light: '#ffffff',
          dark: '#d2ccc0',
          inner: '#e6dfd2',
          nose: '#b98a86',
          brow: '#a59c8c',
          sheen: '#e6dfd2',
          cere: '#ffffff',
          iris: '#4a3a3a',
          rim: '#a59c8c',
          neck: '#ece8df'
        }
      }
    },
    ears: null,
    skull: (p, c) =>
      p.path(round(44, -44, 42, -4), c.coat) +
      // The shimmer at the throat: green, then violet.
      p.path('M-41,12 C-28,22 28,22 41,12 C38,32 22,42 0,42 C-22,42 -38,32 -41,12 Z', c.inner, 'opacity="0.85"') +
      p.path('M-33,27 C-20,34 20,34 33,27 C26,38 14,42 0,42 C-14,42 -26,38 -33,27 Z', c.sheen, 'opacity="0.85"'),
    over: (p, c) =>
      p.path('M-7,8 Q0,3 7,8 Q5,19 0,25 Q-5,19 -7,8 Z', c.nose) +
      // The cere: the white swelling at the root of the bill.
      p.ellipse(-4.2, 6, 5, 4.2, c.cere) +
      p.ellipse(4.2, 6, 5, 4.2, c.cere),
    eyes: { x: 19, y: -8, r: 5.2, kind: 'iris', pupil: 0.52 },
    brows: { y: -19.5, half: 6.5, weight: 3.2 },
    mouth: {
      kind: 'beak',
      hinge: [9, 14],
      swing: 0,
      fall: 6,
      lower: (p, c) => p.path('M-4.5,13 Q0,27 4.5,13 Z', shade(c.nose, -0.3))
    },
    top: -44,
    cheek: 44,
    hat: { y: 0, s: 0.92 }
  },

  // --- Europe ----------------------------------------------------------------------------------------------------

  reindeer: {
    label: 'Reindeer',
    palette: {
      coat: '#9c8874',
      light: '#f6f1e6',
      dark: '#6e5c4c',
      inner: '#d9bfa8',
      nose: '#3a2e2c',
      brow: '#4a3a2e',
      antler: '#d9c9a8',
      neck: '#efe9dc'
    },
    // Antlers: slender and branching, with a tine that reaches forward over the brow.
    back: (p, c) =>
      p.both((k) =>
        p.line(
          `M${k * 14},-40 C${k * 22},-62 ${k * 44},-70 ${k * 56},-96 M${k * 26},-62 L${k * 20},-84 M${k * 38},-72 L${k * 36},-98 M${k * 48},-82 L${k * 66},-86 M${k * 16},-46 C${k * 22},-50 ${k * 30},-50 ${k * 36},-44`,
          c.antler,
          6.5
        )
      ),
    ears: {
      pivot: [34, -28],
      range: 1.2,
      draw: (p, c, k) => sideEar(p, k, 31, -27, 28, c.dark, c.inner)
    },
    skull: (p, c) => p.path(longFace(35, 55), c.coat) + p.both((k) => p.circle(k * 20, -11, 9, c.light, 'opacity="0.45"')),
    snout: (p, c) => p.ellipse(0, 38, 22, 16.5, c.light) + nose(p, c.nose, 27, 9, 41),
    eyes: { x: 20, y: -11, r: 4.8, kind: 'dot' },
    brows: { y: -23, half: 7, weight: 3.6 },
    mouth: { kind: 'lips', y: 44.5, half: 8.5, depth: 0.8 },
    drop: 0,
    top: -45,
    cheek: 36,
    hat: { y: 0, s: 0.8, backOver: true, earsOver: true }
  },

  boar: {
    label: 'Wild boar',
    palette: {
      coat: '#6a5a4c',
      light: '#9a8a78',
      dark: '#43382e',
      inner: '#8a6f68',
      nose: '#3a2c2c',
      brow: '#2c241e',
      disc: '#b08f88',
      tusk: '#fffaf0'
    },
    // The ridge of bristles that stands up along the crown.
    back: (p, c) => p.path('M-22,-34 L-17,-58 L-10,-42 L-4,-64 L3,-43 L10,-62 L16,-41 L23,-54 L25,-32 Z', c.dark),
    ears: {
      pivot: [30, -34],
      range: 1.2,
      draw: (p, c, k) => pointEar(p, k, c.dark, c.inner, [47, -18, 44, -62, 14, -42], 6)
    },
    // A wedge: broad between the ears, running down to the disc of the snout.
    skull: (p, c) =>
      p.path(
        sym(-44, [
          [26, -44, 44, -34, 46, -12],
          [46, 10, 36, 28, 27, 42],
          [22, 54, 12, 58, 0, 58]
        ]),
        c.coat
      ) +
      p.both((k) => p.ellipse(k * 30, 14, 12, 16, c.light, 'opacity="0.55"')) +
      p.line('M-10,-36 l-1,10 M0,-38 l0,11 M10,-36 l1,10 M-34,-8 l-4,7 M34,-8 l4,7', c.dark, 2.4, 'opacity="0.7"'),
    snout: (p, c) =>
      p.path('M-15,14 C-18,30 -19,42 -17,50 Q0,62 17,50 C19,42 18,30 15,14 Q0,8 -15,14 Z', c.light) +
      p.ellipse(0, 43, 15.5, 11, c.disc) +
      nostrils(p, c.nose, 43, 6, 2.6, 4),
    // Tusks: up and out from the lower jaw.
    over: (p, c) => p.both((k) => p.path(`M${k * 14},52 C${k * 22},50 ${k * 27},42 ${k * 25},31 C${k * 22},38 ${k * 18},43 ${k * 13},45 Z`, c.tusk)),
    eyes: { x: 20, y: -11, r: 4.4, kind: 'dot' },
    brows: { y: -22, half: 7.5, weight: 4.2 },
    mouth: { kind: 'lips', y: 56, half: 8, depth: 0.6 },
    drop: 0,
    top: -44,
    cheek: 46,
    hat: { y: 0, s: 0.96, earsOver: true }
  },

  lynx: {
    label: 'Lynx',
    palette: {
      coat: '#c9a57a',
      light: '#fbf3e4',
      dark: '#96744c',
      inner: '#f6e6d0',
      nose: '#c9707a',
      brow: '#4a3828',
      tuft: '#2f2622',
      iris: '#e8c24a',
      rim: '#3a2c20'
    },
    ears: {
      pivot: [28, -32],
      range: 1.3,
      // Each ear ends in a long black tuft.
      draw: (p, c, k) =>
        p.line(`M${k * 39},-62 L${k * 45},-92`, c.tuft, 4.4) +
        pointEar(p, k, c.coat, c.inner, [46, -18, 40, -68, 9, -40], 4) +
        p.path(`M${k * 36},-58 L${k * 40},-69 L${k * 44},-56 Z`, c.tuft)
    },
    // The ruff: the cheeks flare down and out into two points.
    skull: (p, c) =>
      p.path(
        sym(-44, [
          [26, -44, 44, -34, 47, -12],
          [49, 0, 56, 14, 66, 32],
          [54, 30, 46, 34, 40, 44],
          [32, 40, 22, 44, 0, 46]
        ]),
        c.coat
      ) +
      p.path(
        'M-66,32 C-52,22 -30,8 -12,6 Q0,16 12,6 C30,8 52,22 66,32 C54,30 46,34 40,44 C32,40 22,44 0,46 C-22,44 -32,40 -40,44 C-46,34 -54,30 -66,32 Z',
        c.light
      ) +
      p.both((k) => p.line(`M${k * 40},22 L${k * 56},28 M${k * 34},30 L${k * 44},38`, c.tuft, 3.2)) +
      p.flat(
        'path d="M-12,-36 h0.1 M-4,-39 h0.1 M5,-38 h0.1 M13,-35 h0.1 M-8,-29 h0.1 M8,-28 h0.1 M-34,-18 h0.1 M35,-17 h0.1"',
        'none',
        `stroke="${c.dark}" stroke-width="3.4" stroke-linecap="round"`
      ),
    snout: (p, c) =>
      p.circle(-8, 19, 11, c.light) + p.circle(8, 19, 11, c.light) + nose(p, c.nose, 9.5, 5.2, 18.5),
    over: (p, c) => whiskers(p, c.light, 17, 20, 18),
    eyes: { x: 19, y: -8, r: 5.8, kind: 'iris', pupil: 0.46 },
    brows: { y: -21, half: 7.5, weight: 3.8 },
    mouth: { kind: 'lips', y: 21, half: 7, depth: 0.95 },
    top: -44,
    cheek: 48,
    hat: { y: 0, s: 0.96, earsOver: true }
  },

  // --- Africa and Asia ---------------------------------------------------------------------------------------------

  camel: {
    label: 'Camel',
    palette: {
      coat: '#d6b07a',
      light: '#ecd3a4',
      dark: '#a8824e',
      inner: '#c99a74',
      nose: '#7a5a3a',
      brow: '#5f4426',
      lash: '#4a341c',
      tuft: '#b08a56'
    },
    ears: {
      pivot: [30, -36],
      range: 1.2,
      draw: (p, c, k) => roundEar(p, k, 34, -40, 9, c.dark, c.inner, 4.5)
    },
    skull: (p, c) =>
      p.path(longFace(35, 60), c.coat) +
      // A woolly topknot.
      p.circle(-10, -42, 11, c.tuft) +
      p.circle(10, -42, 11, c.tuft) +
      p.circle(0, -48, 11, c.tuft),
    // A split upper lip that hangs over the lower, and nostrils she can close.
    snout: (p, c) =>
      p.path('M-25,30 C-27,18 -14,12 0,14 C14,12 27,18 25,30 C27,44 16,52 0,50 C-16,52 -27,44 -25,30 Z', c.light) +
      p.both((k) => p.line(`M${k * 7},22 Q${k * 12},25 ${k * 14},31`, c.nose, 2.6)) +
      p.line('M0,30 L0,44', c.nose, 2.2, 'opacity="0.8"'),
    // Heavy lids and long lashes: unimpressed before she has heard a word.
    over: (p, c) => p.both((k) => p.line(`M${k * 13},-14 l${k * -2},-4 M${k * 27},-14 l${k * 3},-4 M${k * 20},-16 l0,-4.5`, c.lash, 1.8)),
    eyes: { x: 20, y: -10, r: 4.8, kind: 'dot' },
    brows: { y: -24, half: 7, weight: 3.6, rest: { y: 1.5, r: -6 } },
    mouth: { kind: 'lips', y: 50, half: 10, depth: 0.7 },
    drop: 0,
    top: -54,
    cheek: 36,
    hat: { y: 6, s: 0.82 }
  },

  yak: {
    label: 'Yak',
    palette: {
      coat: '#4d3b34',
      light: '#d2c0aa',
      dark: '#2f2420',
      inner: '#8a6f62',
      nose: '#5a4640',
      brow: '#c9b8a6',
      hair: '#2f2420',
      horn: '#d9d2c4',
      lash: '#c9b8a6',
      mouth: '#3a2c28'
    },
    variants: {
      white: {
        label: 'White yak',
        palette: {
          coat: '#efe9df',
          light: '#fbf7ef',
          dark: '#c9bfb0',
          inner: '#e6b8b0',
          nose: '#b98f86',
          brow: '#8a7c6c',
          hair: '#ddd4c6',
          horn: '#8a8078',
          lash: '#8a7c6c',
          mouth: '#a8806f'
        }
      }
    },
    // Horns that sweep out and then up, and the long hair that hangs to either side of the face.
    back: (p, c) =>
      p.both(
        (k) =>
          p.path(
            `M${k * 22},-36 C${k * 46},-32 ${k * 74},-40 ${k * 80},-78 C${k * 70},-60 ${k * 50},-52 ${k * 20},-52 Z`,
            c.horn
          ) +
          p.path(
            `M${k * 24},-38 C${k * 58},-34 ${k * 62},16 ${k * 54},60 L${k * 46},48 L${k * 40},64 L${k * 32},50 L${k * 26},62 Z`,
            c.hair
          )
      ),
    ears: {
      pivot: [38, -20],
      range: 0.8,
      draw: (p, c, k) => sideEar(p, k, 36, -18, 24, c.dark, c.inner)
    },
    skull: (p, c) =>
      p.path(longFace(39, 56), c.coat) +
      // The fringe, down to the eyes.
      p.path(
        'M-36,-36 C-22,-52 22,-52 36,-36 L33,-12 L26,-24 L18,-8 L10,-22 L3,-7 L-4,-22 L-12,-8 L-20,-24 L-28,-12 L-34,-22 Z',
        c.hair
      ),
    snout: (p, c) => p.ellipse(0, 38, 27, 18, c.light) + nostrils(p, c.nose, 32, 11, 3.4, 4.8, 16),
    eyes: { x: 21, y: -10, r: 4.6, kind: 'dot' },
    brows: { y: -20, half: 7, weight: 3.6 },
    mouth: { kind: 'lips', y: 47.5, half: 10, depth: 0.7 },
    drop: 0,
    top: -46,
    cheek: 42,
    hat: { y: 0, s: 0.88, backOver: true }
  },

  crane: {
    label: 'Crane',
    palette: {
      coat: '#f7f5ef',
      light: '#ffffff',
      dark: '#d3cec2',
      inner: '#d8402c',
      nose: '#a8a07a',
      brow: '#8f8776',
      black: '#2c2d35',
      neck: '#2c2d35',
      iris: '#3a2c2c',
      rim: '#2c2d35'
    },
    ears: null,
    skull: (p, c) =>
      p.path(round(43, -44, 42, -4), c.coat) +
      // The red crown.
      p.path('M-24,-39 C-12,-47 12,-47 24,-39 C18,-30 8,-27 0,-27 C-8,-27 -18,-30 -24,-39 Z', c.inner) +
      // Black from the cheeks down the throat.
      p.path('M-43,2 C-34,8 -20,6 -11,0 Q0,8 11,0 C20,6 34,8 43,2 C42,28 24,42 0,42 C-24,42 -42,28 -43,2 Z', c.black),
    over: (p, c) =>
      p.path('M-8,2 C-8,-6 8,-6 8,2 L3,44 Q0,49 -3,44 Z', c.nose) +
      p.flat('path d="M-5.5,0 C-4,-4 4,-4 5.5,0 Q0,3 -5.5,0 Z"', '#ffffff', 'opacity="0.4"') +
      p.line('M0,6 L0,40', shade(c.nose, -0.25), 1.6, 'opacity="0.6"'),
    eyes: { x: 19, y: -11, r: 4.8, kind: 'dot' },
    brows: { y: -22, half: 7, weight: 3.4 },
    mouth: {
      kind: 'beak',
      hinge: [9, 12],
      swing: 0,
      fall: 7,
      lower: (p, c) => p.path('M-6,10 L0,46 L6,10 Z', shade(c.nose, -0.3))
    },
    top: -44,
    cheek: 43,
    hat: { y: 0, s: 0.9 }
  },

  tanuki: {
    label: 'Tanuki',
    palette: {
      coat: '#b48e62',
      light: '#f3e4c8',
      dark: '#7f5f3c',
      inner: '#4a3a30',
      nose: '#2f2530',
      brow: '#e9d6b4',
      patch: '#4a3a30',
      lash: '#e9d6b4'
    },
    ears: {
      pivot: [30, -32],
      range: 1,
      draw: (p, c, k) => roundEar(p, k, 35, -37, 12, c.patch, c.coat, 6.5)
    },
    // A round face in a wide ruff of fur.
    skull: (p, c) =>
      p.path(
        sym(-43, [
          [26, -43, 42, -36, 45, -16],
          [47, -4, 58, 4, 62, 16],
          [56, 18, 54, 24, 56, 30],
          [46, 34, 30, 46, 0, 46]
        ]),
        c.coat
      ) +
      p.path('M-13,-42 C-8,-47 8,-47 13,-42 C9,-28 5,-16 0,-8 C-5,-16 -9,-28 -13,-42 Z', c.light, 'opacity="0.6"'),
    // The dark patches fall from the eyes down the cheeks, like tear tracks; they don't meet over the nose.
    mask: (p, c) =>
      p.both((k) => p.ellipse(k * 24, 3, 13.5, 21, c.patch, `transform="rotate(${k * -22} ${k * 24} 3)"`)),
    snout: (p, c) => p.ellipse(0, 20, 16, 13.5, c.light) + nose(p, c.nose, 9.5, 6.5, 21),
    eyes: { x: 19, y: -7, r: 5, kind: 'sclera', pupil: 0.62 },
    brows: { y: -21, half: 7, weight: 3.6 },
    mouth: { kind: 'lips', y: 23.5, half: 7.5, depth: 0.9 },
    top: -43,
    cheek: 48,
    hat: { y: 0, s: 0.96, earsOver: true }
  },

  orangutan: {
    label: 'Orangutan',
    palette: {
      coat: '#d2692a',
      light: '#d9b094',
      dark: '#a24a18',
      inner: '#8a6456',
      nose: '#4a342e',
      brow: '#3a2620',
      face: '#8a6456',
      mouth: '#4a342e'
    },
    // Long red hair, all round the face and down into a beard.
    back: (p, c) =>
      p.path('M-34,-36 L-28,-58 L-20,-44 L-13,-64 L-5,-46 L2,-66 L9,-46 L17,-62 L23,-43 L31,-54 L34,-34 Z', c.coat) +
      p.ellipse(0, -2, 54, 50, c.coat) +
      p.path('M-50,6 L-58,34 L-44,28 L-46,52 L-30,40 L-24,60 L-10,46 L0,62 L10,46 L24,60 L30,40 L46,52 L44,28 L58,34 L50,6 Z', c.dark),
    ears: {
      pivot: [42, -4],
      range: 0.5,
      draw: (p, c, k) => roundEar(p, k, 43, -4, 8, c.face, c.light, 4)
    },
    // The bare face: narrow across the eyes, wide at the jaw.
    skull: (p, c) =>
      p.path(
        sym(-36, [
          [20, -36, 34, -28, 35, -10],
          [36, 2, 44, 10, 44, 26],
          [44, 42, 26, 50, 0, 50]
        ]),
        c.face
      ),
    mask: (p, c) => p.circle(-14, -9, 15, c.light) + p.circle(14, -9, 15, c.light),
    snout: (p, c) => p.ellipse(0, 26, 31, 21, c.light) + nostrils(p, c.nose, 14, 4, 1.8, 2.8, 14),
    eyes: { x: 14, y: -9, r: 4.6, kind: 'dot' },
    brows: { y: -19.5, half: 6.5, weight: 3.4 },
    mouth: { kind: 'lips', y: 31, half: 14, depth: 0.8 },
    top: -48,
    cheek: 50,
    hat: { y: 2, s: 0.98 }
  },

  // --- And one so the lion isn't the only lion ---------------------------------------------------------------------

  lioness: {
    label: 'Lioness',
    palette: {
      coat: '#e9b860',
      light: '#fbecc8',
      dark: '#c08e38',
      inner: '#e0a070',
      nose: '#8a4a34',
      brow: '#8f6220',
      back: '#6a4a2a',
      iris: '#e0a83a',
      rim: '#6a4a2a'
    },
    ears: {
      pivot: [30, -32],
      range: 1.1,
      // Dark on the back of the ear, as a lion's are.
      draw: (p, c, k) => roundEar(p, k, 37, -37, 14.5, c.back, c.inner, 8)
    },
    // The same head as the lion, with no mane to hide how long it is.
    skull: (p, c) =>
      p.path(
        sym(-45, [
          [26, -45, 44, -34, 46, -10],
          [48, 8, 44, 28, 34, 38],
          [24, 45, 12, 46, 0, 46]
        ]),
        c.coat
      ) + p.both((k) => p.flat(`ellipse cx="${k * 29}" cy="20" rx="13" ry="14"`, c.light, 'opacity="0.7"')),
    snout: (p, c) => p.ellipse(0, 19, 22, 17, c.light) + nose(p, c.nose, 5.5, 8.5, 21),
    over: (p, c) => pips(p, c.dark, 16) + whiskers(p, c.light, 18, 20, 19),
    eyes: { x: 18, y: -9, r: 5.2, kind: 'iris', pupil: 0.46 },
    brows: { y: -21, half: 7.5, weight: 3.6 },
    mouth: { kind: 'lips', y: 23, half: 8.5, depth: 1 },
    top: -45,
    cheek: 46,
    hat: { y: 0, s: 0.96, earsOver: true }
  }
}
