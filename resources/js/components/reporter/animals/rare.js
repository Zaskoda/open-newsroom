// The rare ones: armor, masks, a tusk, tentacles. See ../animals.js for what each field means.

import { blush, nose, roundEar, sym, whiskers } from './kit'

/** A face that narrows to a pointed snout. `w` is its half-width at the eyes. */
const pointed = (w, top = -44, bottom = 54) =>
  sym(top, [
    [w * 0.6, top, w, top + 12, w, -6],
    [w, 12, w - 12, 30, 17, bottom - 12],
    [13, bottom - 4, 7, bottom, 0, bottom]
  ])

export const RARE = {
  armadillo: {
    label: 'Armadillo',
    palette: {
      coat: '#cbb5a4',
      light: '#e6d6c8',
      dark: '#8f7b6c',
      inner: '#ecc7bb',
      nose: '#6b5a4e',
      brow: '#6b5a4e',
      plate: '#948071'
    },
    ears: {
      pivot: [22, -38],
      range: 1.2,
      draw: (p, c, k) =>
        `<g transform="rotate(${k * 16} ${k * 22} -38)">` +
        p.ellipse(k * 24, -56, 10.5, 23, c.coat) +
        p.ellipse(k * 24, -55, 5.2, 16, c.inner) +
        '</g>'
    },
    skull: (p, c) =>
      p.path(pointed(39, -43, 54), c.coat) +
      // The plate of armor on her forehead, in bands.
      p.path('M-37,-12 C-36,-48 36,-48 37,-12 Q0,-26 -37,-12 Z', c.plate) +
      p.line('M-31,-24 Q0,-38 31,-24 M-22,-35 Q0,-44 22,-35', c.light, 1.8, 'opacity="0.55"'),
    snout: (p, c) => p.ellipse(0, 40, 13.5, 12, c.light) + nose(p, c.nose, 31.5, 6, 42),
    eyes: { x: 17, y: 1, r: 4.4, kind: 'dot' },
    brows: { y: -10, half: 6.5, weight: 3.2 },
    mouth: { kind: 'lips', y: 44.5, half: 6, depth: 0.85 },
    drop: 0,
    top: -43,
    cheek: 39,
    hat: { y: 0, s: 0.82, earsOver: true }
  },

  pangolin: {
    label: 'Pangolin',
    palette: {
      coat: '#cfa672',
      light: '#ead4b0',
      dark: '#8a6238',
      inner: '#b98a55',
      nose: '#5a3d24',
      brow: '#5a3d24',
      scale: '#8f683c'
    },
    ears: null,
    skull: (p, c) =>
      p.path(pointed(41, -44, 56), c.coat) +
      // Scales, overlapping down from the crown.
      [
        [-22, -35],
        [0, -39],
        [22, -35],
        [-33, -23],
        [-11, -25],
        [11, -25],
        [33, -23]
      ]
        .map(([x, y]) =>
          p.path(
            `M${x - 12.5},${y - 5} Q${x},${y - 14} ${x + 12.5},${y - 5} Q${x + 7},${y + 10} ${x},${y + 13} Q${x - 7},${y + 10} ${x - 12.5},${y - 5} Z`,
            c.scale
          )
        )
        .join(''),
    snout: (p, c) => p.ellipse(0, 41, 13, 12.5, c.light) + nose(p, c.nose, 33, 5.5, 43),
    eyes: { x: 17, y: 4, r: 4.3, kind: 'dot' },
    brows: { y: -6.5, half: 6.5, weight: 3.2 },
    mouth: { kind: 'lips', y: 46, half: 5.5, depth: 0.85 },
    drop: 0,
    top: -46,
    cheek: 41,
    hat: { y: 0, s: 0.86 }
  },

  quokka: {
    label: 'Quokka',
    palette: { coat: '#a8845f', light: '#dfc8a8', dark: '#7a5a3f', inner: '#6f5038', nose: '#2f2530', brow: '#5a3f28' },
    ears: {
      pivot: [30, -34],
      range: 1.1,
      draw: (p, c, k) => roundEar(p, k, 33, -41, 13, c.coat, c.inner, 7.5)
    },
    skull: (p, c) =>
      p.path(
        sym(-44, [
          [26, -44, 44, -32, 46, -8],
          [50, 4, 55, 12, 53, 24],
          [49, 40, 26, 46, 0, 46]
        ]),
        c.coat
      ) + blush(p, '#e08a7a', 38, 16, 8.5, 5.5),
    snout: (p, c) => p.ellipse(0, 20, 22, 16, c.light) + nose(p, c.nose, 8, 8, 22),
    eyes: { x: 19, y: -9, r: 5, kind: 'dot' },
    brows: { y: -21, half: 7, weight: 3.4 },
    mouth: { kind: 'lips', y: 25, half: 10.5, depth: 0.95 },
    top: -44,
    cheek: 47,
    hat: { y: 0, s: 0.96, earsOver: true }
  },

  meerkat: {
    label: 'Meerkat',
    palette: {
      coat: '#d8b98a',
      light: '#f3e4c6',
      dark: '#6b5038',
      inner: '#4f3a28',
      nose: '#2f2530',
      brow: '#6b5038',
      patch: '#6b5038',
      lash: '#e9d9b8'
    },
    ears: {
      pivot: [38, -18],
      range: 1,
      draw: (p, c, k) => roundEar(p, k, 40, -19, 9.5, c.dark, c.inner, 4.5)
    },
    skull: (p, c) =>
      p.path(
        sym(-46, [
          [22, -46, 41, -34, 41, -8],
          [41, 16, 26, 44, 0, 46]
        ]),
        c.coat
      ),
    mask: (p, c) =>
      p.both((k) => p.ellipse(k * 17, -6, 12.5, 10.5, c.patch, `transform="rotate(${k * 14} ${k * 17} -6)"`)),
    snout: (p, c) => p.ellipse(0, 21, 14.5, 13, c.light) + nose(p, c.nose, 12, 5.5, 23.5),
    eyes: { x: 17, y: -6, r: 4.8, kind: 'sclera', pupil: 0.64 },
    brows: { y: -21, half: 6.5, weight: 3.4 },
    mouth: { kind: 'lips', y: 26, half: 6, depth: 0.9 },
    top: -46,
    cheek: 41,
    hat: { y: 0, s: 0.86 }
  },

  lemur: {
    label: 'Lemur',
    palette: {
      coat: '#eef0f3',
      light: '#ffffff',
      dark: '#9aa0ab',
      inner: '#ffffff',
      nose: '#3a343f',
      brow: '#2f2a33',
      patch: '#2f2a33',
      iris: '#f2a33b',
      rim: '#17141a',
      mouth: '#e6e8ec'
    },
    ears: {
      pivot: [34, -30],
      range: 1,
      draw: (p, c, k) => roundEar(p, k, 40, -35, 14.5, c.dark, c.inner, 8)
    },
    skull: (p, c) =>
      p.path(
        sym(-44, [
          [28, -44, 46, -32, 48, -8],
          [50, 12, 32, 44, 0, 44]
        ]),
        c.coat
      ) +
      // The grey cap, coming to a point between her eyes.
      p.path('M-47,-12 C-46,-34 -28,-44 0,-44 C28,-44 46,-34 47,-12 Q24,-26 0,-14 Q-24,-26 -47,-12 Z', c.dark),
    mask: (p, c) =>
      p.both((k) =>
        p.flat(
          `path d="M${k * 7},-7 L${k * 29},-17 L${k * 32},3 L${k * 15},8 Z"`,
          c.patch,
          `stroke="${c.patch}" stroke-width="6" stroke-linejoin="round"`
        )
      ),
    snout: (p, c) =>
      p.ellipse(0, 20, 14, 12.5, c.nose) +
      p.flat('ellipse cx="-2.6" cy="12.5" rx="3.4" ry="1.6"', '#ffffff', 'opacity="0.3"'),
    eyes: { x: 19, y: -5, r: 5.6, kind: 'iris', pupil: 0.44 },
    brows: { y: -24.5, half: 7, weight: 3.4 },
    mouth: { kind: 'lips', y: 24.5, half: 6, depth: 0.9 },
    top: -44,
    cheek: 48,
    hat: { y: 0, s: 0.98, earsOver: true }
  },

  opossum: {
    label: 'Opossum',
    palette: {
      coat: '#f3f0ec',
      light: '#ffffff',
      dark: '#a9a6a8',
      inner: '#f3b3c4',
      nose: '#e8879b',
      brow: '#6b686a',
      ear: '#3a343f'
    },
    ears: {
      pivot: [32, -32],
      range: 1,
      draw: (p, c, k) => roundEar(p, k, 38, -38, 15.5, c.ear, c.inner, 8.5)
    },
    skull: (p, c) =>
      p.path(pointed(45, -44, 54), c.coat) +
      // The grey of her coat, drawn back from a white face.
      p.path('M-45,-4 C-46,-32 -28,-44 0,-44 C28,-44 46,-32 45,-4 Q30,-30 0,-32 Q-30,-30 -45,-4 Z', c.dark),
    snout: (p, c) => p.ellipse(0, 38, 12, 10.5, c.light) + p.ellipse(0, 38.5, 7, 5.6, c.nose),
    over: (p, c) => whiskers(p, c.dark, 34, 13, 22),
    eyes: { x: 17, y: -3, r: 4.7, kind: 'dot' },
    brows: { y: -15, half: 6.5, weight: 3.2 },
    mouth: { kind: 'lips', y: 46.5, half: 5.5, depth: 0.85 },
    drop: 0,
    top: -44,
    cheek: 45,
    hat: { y: 0, s: 0.96, earsOver: true }
  },

  bat: {
    label: 'Bat',
    palette: {
      coat: '#75648a',
      light: '#9a89ae',
      dark: '#4a3d5e',
      inner: '#3d3250',
      nose: '#3d3250',
      brow: '#d9d0e6',
      lash: '#d9d0e6',
      mouth: '#2a2238'
    },
    variants: {
      fruit: {
        label: 'Fruit bat',
        palette: {
          coat: '#b0723e',
          light: '#d99a5e',
          dark: '#5a3a2a',
          inner: '#3f2a22',
          nose: '#3f2a22',
          brow: '#f3dcc0',
          lash: '#f3dcc0',
          mouth: '#33201a'
        }
      }
    },
    ears: {
      pivot: [26, -30],
      range: 1.1,
      draw: (p, c, k) =>
        p.path(
          `M${k * 45},-10 C${k * 66},-40 ${k * 58},-76 ${k * 42},-84 C${k * 30},-66 ${k * 13},-54 ${k * 8},-36 Z`,
          c.coat
        ) +
        p.path(
          `M${k * 40},-22 C${k * 54},-44 ${k * 50},-64 ${k * 43},-70 C${k * 34},-58 ${k * 24},-48 ${k * 20},-36 Z`,
          c.inner
        )
    },
    skull: (p, c) =>
      p.path(
        sym(-42, [
          [26, -42, 46, -30, 47, -4],
          [48, 22, 28, 43, 0, 43]
        ]),
        c.coat
      ) + p.ellipse(0, 22, 24, 17, c.light),
    snout: (p, c) =>
      p.flat(
        'path d="M-6,10 L0,3.5 L6,10 L0,15.5 Z"',
        c.nose,
        `stroke="${c.nose}" stroke-width="3" stroke-linejoin="round"`
      ),
    over: (p) => p.both((k) => p.flat(`path d="M${k * 3.4},24.5 l${k * 2.6},7.5 l${k * 2.6},-7.5 Z"`, '#ffffff')),
    eyes: { x: 18, y: -8, r: 6, kind: 'sclera', pupil: 0.6 },
    brows: { y: -21.5, half: 7, weight: 3.4 },
    mouth: { kind: 'lips', y: 24, half: 9, depth: 0.95 },
    top: -42,
    cheek: 47,
    hat: { y: 0, s: 0.96, earsOver: true }
  },

  narwhal: {
    label: 'Narwhal',
    palette: {
      coat: '#8fb3d9',
      light: '#dbe9f6',
      dark: '#6a90ba',
      inner: '#f3b3c4',
      nose: '#4f77a3',
      brow: '#4f77a3',
      mouth: '#4f77a3',
      tusk: '#f6e8cf'
    },
    ears: null,
    back: (p, c) =>
      p.path('M-6.5,-38 L3,-98 L11.5,-38 Z', c.tusk) +
      p.line('M-3.6,-50 L8.6,-56 M-1.8,-63 L7,-67.5 M0,-76 L5.4,-79 M1.6,-87 L4,-88.4', '#c9b48a', 1.8),
    skull: (p, c) =>
      p.path(
        sym(-44, [
          [32, -44, 53, -28, 53, 0],
          [53, 28, 32, 44, 0, 44]
        ]),
        c.coat
      ) +
      p.ellipse(0, 29, 35, 14, c.light) +
      blush(p, c.inner, 37, 12, 8, 5) +
      p.flat('circle cx="-30" cy="-22" r="3"', c.dark, 'opacity="0.5"') +
      p.flat('circle cx="-22" cy="-31" r="2"', c.dark, 'opacity="0.5"') +
      p.flat('circle cx="31" cy="-24" r="2.4"', c.dark, 'opacity="0.5"'),
    eyes: { x: 26, y: -4, r: 5, kind: 'dot' },
    brows: { y: -16.5, half: 6.5, weight: 3.2 },
    mouth: { kind: 'lips', y: 13, half: 20, depth: 0.5 },
    top: -44,
    cheek: 53,
    hat: { y: 0, s: 1.04, backOver: true }
  },

  octopus: {
    label: 'Octopus',
    palette: {
      coat: '#e7798f',
      light: '#f8bcc8',
      dark: '#c2566e',
      inner: '#fbd9e0',
      nose: '#a8405a',
      brow: '#a8405a',
      mouth: '#a8405a',
      iris: '#fbeaa8',
      rim: '#8f3550'
    },
    variants: {
      blue: {
        label: 'Blue octopus',
        palette: {
          coat: '#5a8fd6',
          light: '#a9c8f0',
          dark: '#3a69ad',
          inner: '#d9e8fb',
          nose: '#2a4f8a',
          brow: '#2a4f8a',
          mouth: '#2a4f8a',
          rim: '#24457a'
        }
      }
    },
    ears: {
      // Two arms, curled up beside her head, that wave the way ears would flick.
      pivot: [44, 26],
      range: 1,
      draw: (p, c, k) =>
        p.path(
          `M${k * 36},34 C${k * 60},38 ${k * 80},20 ${k * 76},-4 C${k * 74},-18 ${k * 60},-20 ${k * 58},-9 C${k * 57},-2 ${k * 66},-2 ${k * 65},6 C${k * 62},16 ${k * 50},16 ${k * 38},12 Z`,
          c.dark
        ) +
        p.flat(`circle cx="${k * 70}" cy="14" r="2.6"`, c.inner, 'opacity="0.8"') +
        p.flat(`circle cx="${k * 62}" cy="23" r="2.8"`, c.inner, 'opacity="0.8"') +
        p.flat(`circle cx="${k * 52}" cy="27" r="2.8"`, c.inner, 'opacity="0.8"')
    },
    skull: (p, c) =>
      p.path(
        sym(-58, [
          [30, -58, 49, -40, 49, -12],
          [49, 18, 38, 40, 0, 43]
        ]),
        c.coat
      ) +
      p.flat('circle cx="-27" cy="-36" r="5"', c.light, 'opacity="0.7"') +
      p.flat('circle cx="-15" cy="-46" r="3"', c.light, 'opacity="0.7"') +
      p.flat('circle cx="24" cy="-42" r="5.6"', c.light, 'opacity="0.7"') +
      p.flat('circle cx="35" cy="-27" r="3.4"', c.light, 'opacity="0.7"') +
      blush(p, c.dark, 33, 16, 8, 5),
    eyes: { x: 18, y: -3, r: 7.6, kind: 'iris', shape: 'bar' },
    brows: { y: -18, half: 7.5, weight: 3.6 },
    mouth: { kind: 'lips', y: 21, half: 9, depth: 0.95 },
    top: -58,
    cheek: 49,
    hat: { y: 0, s: 0.94 }
  }
}
