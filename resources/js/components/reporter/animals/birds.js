// Birds: a beak instead of lips, so the eyes and brows carry the mood. See ../animals.js for the fields.

import { blush, round } from './kit'
import { shade } from '../paint'

export const BIRDS = {
  owl: {
    label: 'Owl',
    palette: {
      coat: '#8a6a4a',
      light: '#eedcbc',
      dark: '#5f4630',
      inner: '#a8845f',
      nose: '#f2b93b',
      brow: '#4a3420',
      iris: '#f6c12f'
    },
    variants: {
      snowy: {
        label: 'Snowy owl',
        palette: {
          coat: '#f1f0ec',
          light: '#ffffff',
          dark: '#bdb8ab',
          inner: '#d9d5ca',
          nose: '#5a5348',
          brow: '#8b8273'
        }
      }
    },
    ears: {
      // The ear tufts.
      pivot: [30, -34],
      range: 1,
      draw: (p, c, k) => p.path(`M${k * 47},-20 Q${k * 54},-50 ${k * 48},-68 Q${k * 26},-56 ${k * 10},-40 Z`, c.dark)
    },
    skull: (p, c) =>
      p.path(round(50), c.coat) +
      p.line(
        'M-30,25 q7,-6 14,0 q7,-6 14,0 q7,-6 14,0 q7,-6 14,0 M-23,34 q7,-6 14,0 q7,-6 14,0 q7,-6 14,0',
        c.dark,
        2.2,
        'opacity="0.7"'
      ),
    // The discs of feathers round each eye.
    mask: (p, c) => p.circle(-19, -7, 24.5, c.light) + p.circle(19, -7, 24.5, c.light),
    over: (p, c) =>
      p.path('M-7.5,5 Q0,0 7.5,5 Q7,15 0,23 Q-7,15 -7.5,5 Z', c.nose) +
      p.flat('path d="M-4.6,5 Q0,2.4 4.6,5 Q0,7.6 -4.6,5 Z"', '#ffffff', 'opacity="0.4"'),
    eyes: { x: 19, y: -7, r: 9.5, kind: 'iris', pupil: 0.56 },
    brows: { y: -24, half: 11, weight: 5, wedge: true, rest: { y: 0, r: 5 } },
    mouth: {
      kind: 'beak',
      hinge: [9, 12],
      swing: 0,
      fall: 7,
      lower: (p, c) => p.path('M-5.5,11 Q0,26 5.5,11 Z', shade(c.nose, -0.3))
    },
    top: -46,
    cheek: 50,
    hat: { y: 0, s: 1, earsOver: true }
  },

  penguin: {
    label: 'Penguin',
    palette: {
      coat: '#30364a',
      light: '#fbfaf7',
      dark: '#1f2333',
      inner: '#f5a13c',
      nose: '#f58a2c',
      brow: '#30364a'
    },
    ears: null,
    skull: (p, c) => p.path(round(50), c.coat),
    mask: (p, c) =>
      p.circle(-17, -5, 23, c.light) +
      p.circle(17, -5, 23, c.light) +
      p.ellipse(0, 19, 31, 22, c.light) +
      blush(p, c.inner, 28, 14, 8, 5),
    over: (p, c) =>
      p.path('M-12,7 Q0,1 12,7 Q8,17 0,23 Q-8,17 -12,7 Z', c.nose) +
      p.flat('path d="M-7,7.5 Q0,4 7,7.5 Q0,10.5 -7,7.5 Z"', '#ffffff', 'opacity="0.35"'),
    eyes: { x: 18, y: -8, r: 5, kind: 'dot' },
    brows: { y: -20, half: 7, weight: 3.6 },
    mouth: {
      kind: 'beak',
      hinge: [9, 14],
      swing: 0,
      fall: 8,
      lower: (p, c) => p.path('M-8,12 Q0,29 8,12 Z', shade(c.nose, -0.3))
    },
    top: -46,
    cheek: 50,
    hat: { y: 0, s: 1 }
  },

  duck: {
    label: 'Duck',
    palette: { coat: '#ffd84d', light: '#ffec9a', dark: '#e0b21f', inner: '#f79a3c', nose: '#f58a2c', brow: '#a8791a' },
    variants: {
      mallard: {
        label: 'Mallard',
        palette: {
          coat: '#2f8a5c',
          light: '#58b384',
          dark: '#1f6541',
          inner: '#f2c94a',
          nose: '#f2c13a',
          brow: '#174a30',
          neck: '#f4f1ea'
        }
      },
      white: {
        label: 'White duck',
        palette: {
          coat: '#f8f6f1',
          light: '#ffffff',
          dark: '#d6d0c4',
          inner: '#f79a3c',
          nose: '#f58a2c',
          brow: '#a59c8c'
        }
      }
    },
    ears: null,
    // The tuft on top.
    back: (p, c) => p.path('M-8,-40 Q-8,-64 3,-52 Q8,-68 17,-40 Z', c.coat),
    skull: (p, c) => p.path(round(48), c.coat) + blush(p, c.inner, 33, 10, 8, 5),
    over: (p, c) =>
      p.path('M-20,9 Q0,-3 20,9 Q22,19 0,20 Q-22,19 -20,9 Z', c.nose) +
      p.flat('ellipse cx="-5" cy="7" rx="1.8" ry="1.2"', shade(c.nose, -0.4)) +
      p.flat('ellipse cx="5" cy="7" rx="1.8" ry="1.2"', shade(c.nose, -0.4)),
    eyes: { x: 18, y: -10, r: 5, kind: 'dot' },
    brows: { y: -22, half: 7, weight: 3.6 },
    mouth: {
      kind: 'beak',
      hinge: [9, 16],
      swing: 0,
      fall: 9,
      lower: (p, c) => p.path('M-15,14 Q0,33 15,14 Z', shade(c.nose, -0.28))
    },
    top: -46,
    cheek: 48,
    hat: { y: 0, s: 0.98 }
  },

  parrot: {
    label: 'Parrot',
    palette: {
      coat: '#e2483d',
      light: '#fbfaf7',
      dark: '#b12f28',
      inner: '#f2b93b',
      nose: '#3a3540',
      brow: '#8f1f1a',
      iris: '#fff1b8',
      rim: '#3a3540'
    },
    variants: {
      blue: {
        label: 'Blue parrot',
        palette: {
          coat: '#2f7fd6',
          light: '#fbfaf7',
          dark: '#1f5aa8',
          inner: '#f2c13a',
          nose: '#3a3540',
          brow: '#163f7a'
        }
      },
      green: {
        label: 'Green parrot',
        palette: {
          coat: '#3fae5a',
          light: '#fbfaf7',
          dark: '#2a8443',
          inner: '#e2483d',
          nose: '#5a4a3a',
          brow: '#1c5f2e'
        }
      }
    },
    ears: {
      // The crest: two feathers that lift.
      pivot: [6, -42],
      range: 1,
      draw: (p, c, k) =>
        p.path(
          `M${k * -2},-40 Q${k * 2},-62 ${k * 14},-70 Q${k * 20},-56 ${k * 18},-40 Z`,
          k < 0 ? c.inner : shade(c.inner, -0.12)
        )
    },
    skull: (p, c) =>
      p.path(round(48), c.coat) +
      p.line('M-36,18 q6,-5 12,0 M24,18 q6,-5 12,0 M-30,27 q6,-5 12,0 M18,27 q6,-5 12,0', c.dark, 2.2),
    // The bare white patch round each eye.
    mask: (p, c) => p.circle(-21, -8, 15.5, c.light) + p.circle(21, -8, 15.5, c.light),
    over: (p, c) =>
      p.path('M-13,0 C-13,-11 13,-11 13,0 C13,14 7,24 0,32 C-7,24 -13,14 -13,0 Z', c.nose) +
      p.flat('path d="M-9.5,-1 C-8,-7 8,-7 9.5,-1 Q0,4 -9.5,-1 Z"', '#ffffff', 'opacity="0.22"'),
    eyes: { x: 21, y: -8, r: 5.6, kind: 'iris', pupil: 0.5 },
    brows: { y: -20, half: 7, weight: 3.6 },
    mouth: {
      kind: 'beak',
      hinge: [9, 14],
      swing: 0,
      fall: 9,
      lower: (p, c) => p.path('M-10,12 Q0,42 10,12 Z', shade(c.nose, 0.18))
    },
    top: -46,
    cheek: 48,
    hat: { y: 0, s: 0.98, earsOver: true }
  }
}
