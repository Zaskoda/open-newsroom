// The familiar ones: known at a glance. See ../animals.js for what each field means.

import { blush, nose, nostrils, pointEar, round, roundEar, sym, whiskers } from './kit'

export const FAMILIAR = {
  panda: {
    label: 'Panda',
    palette: {
      coat: '#f8f7f3',
      light: '#ffffff',
      dark: '#d8d6cf',
      inner: '#4a434f',
      nose: '#2f2a33',
      brow: '#2f2a33',
      patch: '#2f2a33',
      lash: '#e8e6e0'
    },
    ears: {
      pivot: [30, -30],
      range: 1,
      draw: (p, c, k) => roundEar(p, k, 37, -38, 17, c.patch, c.inner, 8)
    },
    skull: (p, c) => p.path(round(50), c.coat),
    mask: (p, c) =>
      p.both((k) => p.ellipse(k * 19, -7, 12.5, 15.5, c.patch, `transform="rotate(${k * -20} ${k * 19} -7)"`)),
    snout: (p, c) => p.ellipse(0, 18, 21, 16, c.light) + nose(p, c.nose, 6.5, 7.5, 20),
    eyes: { x: 19, y: -8, r: 5.4, kind: 'sclera', pupil: 0.62 },
    brows: { y: -26, half: 7, weight: 3.6 },
    mouth: { kind: 'lips', y: 22, half: 8, depth: 1 },
    top: -46,
    cheek: 50,
    hat: { y: 0, s: 1, earsOver: true }
  },

  fox: {
    label: 'Fox',
    palette: { coat: '#e9772f', light: '#fff4e4', dark: '#b9541c', inner: '#fbdcc0', nose: '#2f2530', brow: '#8a3c12' },
    variants: {
      arctic: {
        label: 'Arctic fox',
        palette: {
          coat: '#eef1f6',
          light: '#ffffff',
          dark: '#c5ccd9',
          inner: '#d9a8b4',
          nose: '#2f2530',
          brow: '#8f98aa'
        }
      }
    },
    ears: {
      pivot: [28, -30],
      range: 1.3,
      draw: (p, c, k) => pointEar(p, k, c.coat, c.inner, [47, -14, 43, -72, 7, -38])
    },
    skull: (p, c) =>
      p.path(
        sym(-44, [
          [26, -44, 44, -32, 48, -10],
          [50, 0, 54, 8, 59, 12],
          [48, 24, 30, 41, 0, 46]
        ]),
        c.coat
      ) +
      // White cheeks and chin; the coat runs down the bridge of the nose between them.
      p.path(
        'M-59,12 C-44,6 -24,0 -11,5 Q0,16 11,5 C24,0 44,6 59,12 C48,24 30,41 0,46 C-30,41 -48,24 -59,12 Z',
        c.light
      ),
    snout: (p, c) => p.ellipse(0, 21, 15, 12, c.light) + nose(p, c.nose, 10, 6.5, 22),
    eyes: { x: 19, y: -9, r: 4.8, kind: 'dot' },
    brows: { y: -21, half: 7.5, weight: 3.6 },
    mouth: { kind: 'lips', y: 24.5, half: 7.5, depth: 0.9 },
    top: -44,
    cheek: 49,
    hat: { y: 0, s: 0.98, earsOver: true }
  },

  cat: {
    label: 'Cat',
    palette: {
      coat: '#8e96a8',
      light: '#e6e9f0',
      dark: '#666e80',
      inner: '#f3b3c4',
      nose: '#e8879b',
      brow: '#4a5060',
      iris: '#a6d455',
      rim: '#3a3f4c'
    },
    variants: {
      ginger: {
        label: 'Ginger cat',
        palette: {
          coat: '#f0a04a',
          light: '#ffe9cc',
          dark: '#c9742a',
          inner: '#f6bfc0',
          nose: '#e8879b',
          brow: '#8f5318',
          iris: '#7fc9a8',
          rim: '#5a3414'
        }
      },
      black: {
        label: 'Black cat',
        palette: {
          coat: '#4a4652',
          light: '#6a6573',
          dark: '#322f39',
          inner: '#8a7f92',
          nose: '#c9839a',
          brow: '#a9a3b3',
          iris: '#f2c94a',
          rim: '#1f1d24',
          mouth: '#26232b'
        }
      }
    },
    ears: {
      pivot: [28, -32],
      range: 1.3,
      draw: (p, c, k) => pointEar(p, k, c.coat, c.inner, [47, -16, 41, -66, 8, -40])
    },
    skull: (p, c) =>
      p.path(
        sym(-44, [
          [26, -44, 44, -34, 49, -10],
          [53, 14, 34, 44, 0, 44]
        ]),
        c.coat
      ) +
      p.flat(
        'path d="M-10,-43 L-5.5,-44 L-6.5,-30 Z M-2.6,-45 L2.6,-45 L0,-29 Z M10,-43 L5.5,-44 L6.5,-30 Z"',
        c.dark
      ) +
      p.both((k) =>
        p.flat(`path d="M${k * 49},-6 L${k * 50},1 L${k * 36},0 Z M${k * 50},6 L${k * 49},13 L${k * 37},10 Z"`, c.dark)
      ),
    snout: (p, c) =>
      p.circle(-7.5, 18, 10.5, c.light) + p.circle(7.5, 18, 10.5, c.light) + nose(p, c.nose, 9.5, 4.6, 17.5),
    over: (p, c) => whiskers(p, c.light, 16, 20),
    eyes: { x: 19, y: -8, r: 6.4, kind: 'iris', shape: 'slit' },
    brows: { y: -22, half: 7, weight: 3.4 },
    mouth: { kind: 'lips', y: 20, half: 6.5, depth: 0.95 },
    top: -44,
    cheek: 50,
    hat: { y: 0, s: 0.98, earsOver: true }
  },

  dog: {
    label: 'Dog',
    palette: { coat: '#d9a066', light: '#f8e6c9', dark: '#8a5a34', inner: '#6f4526', nose: '#2f2530', brow: '#7a4c26' },
    variants: {
      white: {
        label: 'White dog',
        palette: {
          coat: '#f4f1ea',
          light: '#ffffff',
          dark: '#b99f82',
          inner: '#9a8166',
          nose: '#2f2530',
          brow: '#9a8b76'
        }
      },
      brown: {
        label: 'Brown dog',
        palette: {
          coat: '#94623f',
          light: '#e6cba8',
          dark: '#5f3a22',
          inner: '#4a2c18',
          nose: '#2f2530',
          brow: '#3f2414'
        }
      }
    },
    ears: {
      pivot: [38, -32],
      range: 0.8,
      draw: (p, c, k) =>
        p.path(
          `M${k * 30},-40 C${k * 50},-48 ${k * 66},-32 ${k * 64},-6 C${k * 63},12 ${k * 50},20 ${k * 44},8 C${k * 40},-6 ${k * 42},-22 ${k * 30},-40 Z`,
          c.dark
        )
    },
    skull: (p, c) => p.path(round(48), c.coat),
    // A patch over one eye.
    mask: (p, c) =>
      p.flat('ellipse cx="19" cy="-9" rx="14" ry="16.5" transform="rotate(-10 19 -9)"', c.dark, 'opacity="0.6"'),
    snout: (p, c) => p.ellipse(0, 18, 23, 17.5, c.light) + nose(p, c.nose, 4.5, 9.5, 20),
    eyes: { x: 19, y: -9, r: 5, kind: 'dot' },
    brows: { y: -22, half: 7.5, weight: 3.8 },
    mouth: { kind: 'lips', y: 22, half: 9, depth: 1 },
    top: -46,
    cheek: 48,
    hat: { y: 0, s: 0.98 }
  },

  mouse: {
    label: 'Mouse',
    palette: { coat: '#b9b2c6', light: '#ece7f3', dark: '#8f879f', inner: '#f3c1cf', nose: '#e8879b', brow: '#6b6480' },
    variants: {
      brown: {
        label: 'Field mouse',
        palette: {
          coat: '#b98c62',
          light: '#f3e0c6',
          dark: '#8f6644',
          inner: '#f2b6ad',
          nose: '#d97a84',
          brow: '#6f4a30'
        }
      },
      white: {
        label: 'White mouse',
        palette: {
          coat: '#f5f2f6',
          light: '#ffffff',
          dark: '#d3cbd8',
          inner: '#f7bccb',
          nose: '#e8879b',
          brow: '#a59bb0'
        }
      }
    },
    ears: {
      pivot: [30, -26],
      range: 0.8,
      draw: (p, c, k) => roundEar(p, k, 40, -37, 25, c.coat, c.inner, 15.5)
    },
    skull: (p, c) => p.path(round(45, -42, 44, 0), c.coat) + blush(p, c.inner, 30, 12, 8, 5),
    snout: (p, c) => p.ellipse(0, 19, 16, 13, c.light) + nose(p, c.nose, 9, 5, 19),
    over: (p, c) =>
      whiskers(p, c.dark, 17, 15, 24) +
      p.flat('rect x="-3.6" y="22.5" width="7.2" height="5.6" rx="1.8"', '#ffffff') +
      p.line('M0,23 L0,27.6', '#d9d3dd', 1),
    eyes: { x: 17, y: -7, r: 5.2, kind: 'dot' },
    brows: { y: -19.5, half: 6.5, weight: 3.2 },
    mouth: { kind: 'lips', y: 22, half: 6.5, depth: 0.9 },
    top: -42,
    cheek: 45,
    hat: { y: 1, s: 0.94, earsOver: true }
  },

  koala: {
    label: 'Koala',
    palette: { coat: '#a9adb8', light: '#dfe2e8', dark: '#858a98', inner: '#f4dfe4', nose: '#3a343f', brow: '#5f6472' },
    ears: {
      pivot: [38, -16],
      range: 0.6,
      draw: (p, c, k) => p.circle(k * 48, -23, 25, c.coat) + p.circle(k * 49, -21, 15, c.inner)
    },
    skull: (p, c) =>
      p.path(round(47, -45, 44, 0), c.coat) + p.ellipse(0, 31, 22, 11, c.light) + blush(p, c.inner, 31, 14, 8, 5),
    over: (p, c) =>
      p.ellipse(0, 8, 10, 14.5, c.nose) + p.flat('ellipse cx="-3" cy="0" rx="3" ry="4.5"', '#ffffff', 'opacity="0.3"'),
    eyes: { x: 21, y: -7, r: 4.6, kind: 'dot' },
    brows: { y: -19, half: 6.5, weight: 3.4 },
    mouth: { kind: 'lips', y: 29, half: 8, depth: 0.9 },
    top: -45,
    cheek: 48,
    hat: { y: 0, s: 0.98 }
  },

  pig: {
    label: 'Pig',
    palette: { coat: '#f7a8b8', light: '#fcc9d3', dark: '#e2839a', inner: '#f58aa2', nose: '#c2566e', brow: '#b5566c' },
    ears: {
      pivot: [30, -34],
      range: 1.2,
      draw: (p, c, k) => pointEar(p, k, c.dark, c.inner, [48, -20, 40, -60, 12, -42], 7)
    },
    skull: (p, c) => p.path(round(50), c.coat) + blush(p, c.inner, 34, 14, 9, 6),
    snout: (p, c) =>
      p.ellipse(0, 12, 18, 13, c.inner) +
      p.flat('ellipse cx="-6" cy="5" rx="7" ry="3"', '#ffffff', 'opacity="0.25"') +
      nostrils(p, c.nose, 12.5, 6.5, 2.8, 4.4),
    eyes: { x: 21, y: -11, r: 4.8, kind: 'dot' },
    brows: { y: -23, half: 7, weight: 3.6 },
    mouth: { kind: 'lips', y: 31.5, half: 9, depth: 0.85 },
    top: -46,
    cheek: 50,
    hat: { y: 0, s: 1, earsOver: true }
  }
}
