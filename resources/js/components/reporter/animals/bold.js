// Big and bold: manes, horns and long faces. See ../animals.js for what each field means.

import { nose, nostrils, pointEar, round, roundEar, sideEar, sym, tufts, whiskers } from './kit'

/** A long face: narrow at the eyes, pinched, then a heavy muzzle. `w` is its half-width at the eyes. */
const longFace = (w, bottom = 56) =>
  sym(-45, [
    [w * 0.58, -45, w, -32, w, -10],
    [w, 3, w - 5, 10, w - 7, 17],
    [w - 1, 24, w, 33, w - 4, bottom - 15],
    [w - 9, bottom - 3, 16, bottom, 0, bottom]
  ])

export const BOLD = {
  lion: {
    label: 'Lion',
    palette: {
      coat: '#f1b54a',
      light: '#fbe8c2',
      dark: '#c98a2a',
      inner: '#e39a66',
      nose: '#7a3b22',
      brow: '#8f5a18',
      mane: '#b3622a'
    },
    back: (p, c) => p.ellipse(0, -2, 58, 56, c.mane) + tufts(p, c.mane, 13, 52, 50, -2, 17),
    ears: {
      pivot: [30, -34],
      range: 1,
      draw: (p, c, k) => roundEar(p, k, 34, -40, 13, c.coat, c.inner, 7)
    },
    skull: (p, c) => p.path(round(44, -44, 44, -2), c.coat),
    snout: (p, c) => p.ellipse(0, 18, 21, 16.5, c.light) + nose(p, c.nose, 5, 8.5, 20),
    over: (p, c) =>
      p.flat(
        'path d="M-13,15 h0.1 M-16,20 h0.1 M-10,21 h0.1 M13,15 h0.1 M16,20 h0.1 M10,21 h0.1"',
        'none',
        `stroke="${c.dark}" stroke-width="2.4" stroke-linecap="round"`
      ),
    eyes: { x: 18, y: -9, r: 4.8, kind: 'dot' },
    brows: { y: -21, half: 7.5, weight: 3.8 },
    mouth: { kind: 'lips', y: 22, half: 8.5, depth: 1 },
    top: -44,
    cheek: 45,
    hat: { y: 0, s: 0.94, earsOver: true }
  },

  tiger: {
    label: 'Tiger',
    palette: {
      coat: '#f39a3c',
      light: '#fff4e4',
      dark: '#c96f1c',
      inner: '#fbe3c8',
      nose: '#e8879b',
      brow: '#3a2a2e',
      stripe: '#3a2a2e'
    },
    variants: {
      white: {
        label: 'White tiger',
        palette: {
          coat: '#f4f2ee',
          light: '#ffffff',
          dark: '#cfcabf',
          inner: '#f1c9d0',
          nose: '#e8879b',
          brow: '#3a2a2e'
        }
      }
    },
    ears: {
      pivot: [30, -30],
      range: 1,
      draw: (p, c, k) => roundEar(p, k, 36, -38, 15.5, c.coat, c.inner, 8.5)
    },
    skull: (p, c) =>
      p.path(round(50), c.coat) +
      p.both((k) => p.flat(`ellipse cx="${k * 32}" cy="16" rx="15" ry="17"`, c.light, 'opacity="0.9"')) +
      p.flat('path d="M-11,-43 L-5.5,-45 L-7,-29 Z M-3,-46 L3,-46 L0,-28 Z M11,-43 L5.5,-45 L7,-29 Z"', c.stripe) +
      p.both((k) =>
        p.flat(
          `path d="M${k * 48},-12 L${k * 49.5},-4 L${k * 33},-5 Z M${k * 49.5},3 L${k * 48.5},11 L${k * 34},7 Z M${k * 46},18 L${k * 43},25 L${k * 33},19 Z"`,
          c.stripe
        )
      ),
    snout: (p, c) => p.ellipse(0, 18, 22, 16.5, c.light) + nose(p, c.nose, 5.5, 7.5, 20),
    over: (p, c) => whiskers(p, c.light, 17, 19, 20),
    eyes: { x: 19, y: -9, r: 4.9, kind: 'dot' },
    brows: { y: -21, half: 7.5, weight: 3.8 },
    mouth: { kind: 'lips', y: 22, half: 8.5, depth: 1 },
    top: -46,
    cheek: 50,
    hat: { y: 0, s: 1, earsOver: true }
  },

  wolf: {
    label: 'Wolf',
    palette: {
      coat: '#8a93a6',
      light: '#f0f2f6',
      dark: '#5d6577',
      inner: '#3d4252',
      nose: '#2f2a33',
      brow: '#3d4252',
      iris: '#f2c44e',
      rim: '#2e3140'
    },
    ears: {
      pivot: [28, -32],
      range: 1.2,
      draw: (p, c, k) => pointEar(p, k, c.dark, c.inner, [44, -18, 38, -74, 8, -40], 4)
    },
    skull: (p, c) =>
      p.path(
        sym(-45, [
          [24, -45, 42, -34, 46, -13],
          [48, -4, 52, 0, 57, 2],
          [54, 6, 52, 9, 50, 12],
          [53, 14, 55, 17, 57, 21],
          [46, 31, 30, 43, 0, 48]
        ]),
        c.coat
      ) +
      p.path(
        'M-57,21 C-44,12 -24,2 -10,5 Q0,16 10,5 C24,2 44,12 57,21 C46,31 30,43 0,48 C-30,43 -46,31 -57,21 Z',
        c.light
      ),
    snout: (p, c) => p.ellipse(0, 22, 17, 16, c.light) + nose(p, c.nose, 8, 7.5, 24),
    eyes: { x: 19, y: -10, r: 5, kind: 'iris', pupil: 0.48 },
    brows: { y: -21, half: 8.5, weight: 4.4, wedge: true, rest: { y: 0, r: 5 } },
    mouth: { kind: 'lips', y: 27, half: 8, depth: 0.95 },
    top: -45,
    cheek: 48,
    hat: { y: 0, s: 0.96, earsOver: true }
  },

  bull: {
    label: 'Bull',
    palette: {
      coat: '#80594a',
      light: '#e3c8aa',
      dark: '#573628',
      inner: '#c99d84',
      nose: '#5a3a30',
      brow: '#33201a',
      horn: '#f3e8cf',
      ring: '#f2b93b'
    },
    variants: {
      black: {
        label: 'Black bull',
        palette: {
          coat: '#5a5560',
          light: '#d9cfc6',
          dark: '#3a3640',
          inner: '#a89aa0',
          nose: '#4a3f48',
          brow: '#25222a'
        }
      }
    },
    back: (p, c) =>
      p.both((k) =>
        p.path(
          `M${k * 22},-34 C${k * 46},-36 ${k * 66},-50 ${k * 62},-78 C${k * 54},-60 ${k * 42},-52 ${k * 20},-50 Z`,
          c.horn
        )
      ),
    ears: {
      pivot: [38, -22],
      range: 1,
      draw: (p, c, k) => sideEar(p, k, 36, -21, 36, c.dark, c.inner)
    },
    skull: (p, c) =>
      p.path(longFace(42, 56), c.coat) +
      p.path('M-15,-43 C-10,-50 10,-50 15,-43 Q9,-30 0,-35 Q-9,-30 -15,-43 Z', c.dark),
    snout: (p, c) => p.ellipse(0, 36, 30, 19, c.light) + nostrils(p, c.nose, 30, 12, 3.6, 5, 16),
    over: (p, c) =>
      `<path d="M-5.5,35 A6.5,6.5 0 1 0 5.5,35" fill="none" stroke="${c.ring}" stroke-width="3" stroke-linecap="round"/>`,
    eyes: { x: 21, y: -12, r: 4.8, kind: 'dot' },
    brows: { y: -24, half: 7.5, weight: 4 },
    mouth: { kind: 'lips', y: 47.5, half: 10, depth: 0.7 },
    drop: 0,
    top: -45,
    cheek: 42,
    hat: { y: 0, s: 0.88, backOver: true, earsOver: true }
  },

  hippo: {
    label: 'Hippo',
    palette: { coat: '#a48fb0', light: '#bfaeca', dark: '#7f6a8c', inner: '#f3b3c4', nose: '#6a5576', brow: '#5f4b6c' },
    ears: {
      pivot: [30, -40],
      range: 1.5,
      draw: (p, c, k) => roundEar(p, k, 32, -45, 10, c.coat, c.inner, 5.5)
    },
    skull: (p, c) =>
      p.path(
        sym(-48, [
          [22, -48, 38, -38, 40, -18],
          [42, -6, 55, 2, 55, 24],
          [55, 44, 32, 52, 0, 52]
        ]),
        c.coat
      ),
    snout: (p, c) => p.ellipse(0, 27, 47, 22.5, c.light) + nostrils(p, c.nose, 15, 17, 3.4, 4.6, 24),
    over: (p) => p.both((k) => p.flat(`rect x="${k * 16 - 4}" y="30" width="8" height="8.5" rx="2.4"`, '#ffffff')),
    eyes: { x: 19, y: -21, r: 4.6, kind: 'dot' },
    brows: { y: -32, half: 6.5, weight: 3.6 },
    mouth: { kind: 'lips', y: 38, half: 24, depth: 0.42 },
    drop: 2,
    top: -48,
    cheek: 47,
    hat: { y: 0, s: 0.84, earsOver: true }
  },

  giraffe: {
    label: 'Giraffe',
    palette: {
      coat: '#f2c35a',
      light: '#fbeed0',
      dark: '#b8742e',
      inner: '#e9a676',
      nose: '#6b4a2e',
      brow: '#6b4a2e',
      horn: '#7a4c26'
    },
    back: (p, c) => p.both((k) => p.rect(k * 15 - 4.5, -74, 9, 34, 4.5, c.coat) + p.circle(k * 15, -75, 7, c.horn)),
    ears: {
      pivot: [34, -30],
      range: 1,
      draw: (p, c, k) => sideEar(p, k, 32, -30, 34, c.coat, c.inner)
    },
    skull: (p, c) =>
      p.path(longFace(38, 56), c.coat) +
      p.flat(
        'path d="M-27,-27 l10,-5 l6,10 l-10,6 Z M15,-36 l11,3 l-3,10 l-11,-3 Z M-31,2 l8,-2 l2,9 l-8,2 Z M23,-3 l8,3 l-3,8 l-8,-3 Z M-7,-41 l9,1 l-1,7 l-8,-1 Z"',
        c.dark,
        `stroke="${c.dark}" stroke-width="3.4" stroke-linejoin="round" opacity="0.85"`
      ),
    snout: (p, c) => p.ellipse(0, 38, 26, 18.5, c.light) + nostrils(p, c.nose, 32, 9.5, 2.8, 4.2, 14),
    eyes: { x: 20, y: -12, r: 4.8, kind: 'dot' },
    brows: { y: -24, half: 7, weight: 3.6 },
    mouth: { kind: 'lips', y: 46, half: 9.5, depth: 0.8 },
    drop: 0,
    top: -45,
    cheek: 38,
    hat: { y: 0, s: 0.8, backOver: true, earsOver: true }
  },

  monkey: {
    label: 'Monkey',
    palette: { coat: '#8a5a3a', light: '#efd3ad', dark: '#5f3a22', inner: '#d9a984', nose: '#7a5438', brow: '#4a2c18' },
    variants: {
      golden: {
        label: 'Golden monkey',
        palette: {
          coat: '#e09a3c',
          light: '#fbe6c4',
          dark: '#b06f1e',
          inner: '#e9b78e',
          nose: '#8a5a34',
          brow: '#7a4a14'
        }
      }
    },
    ears: {
      pivot: [44, -2],
      range: 0.5,
      draw: (p, c, k) => roundEar(p, k, 49, -3, 15.5, c.light, c.inner, 8.5)
    },
    skull: (p, c) => p.path(round(48), c.coat),
    mask: (p, c) => p.circle(-15, -9, 19.5, c.light) + p.circle(15, -9, 19.5, c.light),
    snout: (p, c) => p.ellipse(0, 19, 28, 20.5, c.light) + nostrils(p, c.nose, 10, 4, 2, 3, 12),
    eyes: { x: 15, y: -9, r: 4.8, kind: 'dot' },
    brows: { y: -21, half: 7, weight: 3.6 },
    mouth: { kind: 'lips', y: 24.5, half: 12.5, depth: 0.85 },
    top: -46,
    cheek: 48,
    hat: { y: 0, s: 0.98 }
  },

  sheep: {
    label: 'Sheep',
    palette: {
      coat: '#4d4654',
      light: '#665e6e',
      dark: '#342f3a',
      inner: '#7a7083',
      nose: '#2a252e',
      brow: '#d6cfdc',
      wool: '#f8f6f1',
      neck: '#f1eee6',
      lash: '#d6cfdc',
      mouth: '#d6cfdc'
    },
    variants: {
      cream: {
        label: 'White-faced sheep',
        palette: {
          coat: '#f3e2c8',
          light: '#fbf1e0',
          dark: '#d3bb98',
          inner: '#efb9b0',
          nose: '#b98a7a',
          brow: '#8f7656',
          lash: '#8f7656',
          mouth: '#a8806f'
        }
      }
    },
    back: (p, c) => p.ellipse(0, -8, 44, 42, c.wool) + tufts(p, c.wool, 11, 43, 40, -8, 17),
    ears: {
      pivot: [34, -6],
      range: 1,
      draw: (p, c, k) => sideEar(p, k, 31, -6, 32, c.coat, c.inner)
    },
    skull: (p, c) =>
      p.path(
        sym(-38, [
          [20, -38, 36, -28, 36, -4],
          [36, 22, 24, 46, 0, 46]
        ]),
        c.coat
      ) +
      p.circle(-23, -31, 14, c.wool) +
      p.circle(23, -31, 14, c.wool) +
      p.circle(-8, -37, 14.5, c.wool) +
      p.circle(8, -37, 14.5, c.wool),
    snout: (p, c) => p.ellipse(0, 27, 17, 13, c.light) + nose(p, c.nose, 19, 5.5, 29),
    eyes: { x: 16, y: -3, r: 6, kind: 'sclera', pupil: 0.55 },
    brows: { y: -16, half: 6.5, weight: 3.4 },
    mouth: { kind: 'lips', y: 31.5, half: 7, depth: 0.9 },
    top: -50,
    cheek: 40,
    hat: { y: 2, s: 0.92 }
  },

  llama: {
    label: 'Llama',
    palette: { coat: '#f3ead9', light: '#fffaf0', dark: '#d3c4a8', inner: '#f0c0b0', nose: '#8a6f5a', brow: '#8a7a62' },
    variants: {
      brown: {
        label: 'Brown llama',
        palette: {
          coat: '#b07a4e',
          light: '#ecd6b4',
          dark: '#84563a',
          inner: '#e0a890',
          nose: '#5f4030',
          brow: '#4f3018'
        }
      }
    },
    ears: {
      pivot: [20, -40],
      range: 1.3,
      draw: (p, c, k) =>
        `<g transform="rotate(${k * 14} ${k * 20} -40)">` +
        p.ellipse(k * 21, -60, 9.5, 24, c.coat) +
        p.ellipse(k * 21, -59, 4.6, 17, c.inner) +
        '</g>'
    },
    skull: (p, c) =>
      p.path(longFace(36, 56), c.coat) +
      p.circle(-19, -37, 13, c.light) +
      p.circle(19, -37, 13, c.light) +
      p.circle(-7, -43, 13, c.light) +
      p.circle(7, -43, 13, c.light),
    snout: (p, c) => p.ellipse(0, 38, 22, 16.5, c.light) + nose(p, c.nose, 29, 6, 40),
    eyes: { x: 19, y: -10, r: 4.8, kind: 'dot' },
    brows: { y: -21, half: 6.5, weight: 3.4 },
    mouth: { kind: 'lips', y: 43, half: 8, depth: 0.85 },
    drop: 0,
    top: -52,
    cheek: 36,
    hat: { y: 4, s: 0.8, earsOver: true }
  }
}
