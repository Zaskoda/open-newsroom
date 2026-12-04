// Less common, with strong faces: known from the head alone. See ../animals.js for what each field means.

import { blush, nose, nostrils, round, roundEar, sym, whiskers } from './kit'
import { shade } from '../paint'

export const UNCOMMON = {
  redPanda: {
    label: 'Red panda',
    palette: {
      coat: '#c9582c',
      light: '#fff6ea',
      dark: '#7a2f18',
      inner: '#c9582c',
      nose: '#2f2530',
      // Her brows are the white spots over a red panda's eyes.
      brow: '#fff6ea'
    },
    ears: {
      pivot: [30, -30],
      range: 1.1,
      draw: (p, c, k) =>
        p.path(`M${k * 50},-22 Q${k * 54},-52 ${k * 40},-58 Q${k * 22},-56 ${k * 14},-40 Z`, c.light) +
        p.path(`M${k * 44},-27 Q${k * 46},-46 ${k * 38},-50 Q${k * 28},-48 ${k * 22},-39 Z`, c.inner)
    },
    skull: (p, c) =>
      p.path(
        sym(-44, [
          [28, -44, 46, -32, 50, -8],
          [55, 12, 36, 44, 0, 44]
        ]),
        c.coat
      ),
    mask: (p, c) =>
      p.both(
        (k) =>
          p.path(
            `M${k * 50},0 C${k * 36},0 ${k * 22},4 ${k * 11},9 L${k * 8},38 C${k * 32},36 ${k * 50},22 ${k * 50},0 Z`,
            c.light
          ) + p.path(`M${k * 23},3 Q${k * 31},16 ${k * 25},33 Q${k * 16},18 ${k * 23},3 Z`, c.dark)
      ),
    snout: (p, c) => p.ellipse(0, 20, 17.5, 13.5, c.light) + nose(p, c.nose, 9.5, 6.5, 21.5),
    eyes: { x: 19, y: -8, r: 4.9, kind: 'dot' },
    brows: { y: -21, half: 6.5, weight: 5.4 },
    mouth: { kind: 'lips', y: 24, half: 7.5, depth: 0.9 },
    top: -44,
    cheek: 50,
    hat: { y: 0, s: 1, earsOver: true }
  },

  raccoon: {
    label: 'Raccoon',
    palette: {
      coat: '#9aa0ab',
      light: '#f5f5f2',
      dark: '#6b717d',
      inner: '#3a343f',
      nose: '#2f2a33',
      // White brows, over the mask.
      brow: '#f5f5f2',
      patch: '#3a343f',
      lash: '#e6e6e2'
    },
    ears: {
      pivot: [30, -30],
      range: 1.1,
      draw: (p, c, k) => roundEar(p, k, 36, -38, 15.5, c.light, c.inner, 8.5)
    },
    skull: (p, c) =>
      p.path(
        sym(-44, [
          [28, -44, 46, -32, 48, -10],
          [50, 0, 54, 6, 58, 10],
          [48, 22, 32, 42, 0, 45]
        ]),
        c.coat
      ) + p.path('M-6,-44 Q0,-26 6,-44 Q0,-47 -6,-44 Z', c.dark),
    mask: (p, c) =>
      p.both((k) => p.ellipse(k * 22, -5, 21, 12.5, c.patch, `transform="rotate(${k * 16} ${k * 22} -5)"`)),
    snout: (p, c) => p.ellipse(0, 20, 17.5, 14.5, c.light) + nose(p, c.nose, 9, 6.5, 21.5),
    eyes: { x: 19, y: -6, r: 5.3, kind: 'sclera', pupil: 0.62 },
    brows: { y: -22.5, half: 8, weight: 4.4 },
    mouth: { kind: 'lips', y: 24, half: 7.5, depth: 0.9 },
    top: -44,
    cheek: 49,
    hat: { y: 0, s: 0.98, earsOver: true }
  },

  capybara: {
    label: 'Capybara',
    palette: { coat: '#b08458', light: '#c9a077', dark: '#8a6240', inner: '#7a5436', nose: '#5a3d24', brow: '#5a3d24' },
    ears: {
      pivot: [30, -42],
      range: 1.5,
      draw: (p, c, k) => roundEar(p, k, 33, -46, 9, c.dark, c.inner, 4.5)
    },
    skull: (p, c) =>
      p.path(
        sym(-47, [
          [30, -47, 46, -42, 46, -20],
          [46, 8, 49, 22, 47, 34],
          [45, 47, 24, 50, 0, 50]
        ]),
        c.coat
      ),
    snout: (p, c) =>
      p.rect(-30, 6, 60, 42, 20, c.light) + nostrils(p, c.nose, 17, 10, 3, 4, 18) + p.line('M0,26 L0,35', c.nose, 2.2),
    eyes: { x: 26, y: -19, r: 4.4, kind: 'dot' },
    // Heavy-lidded and unbothered, before any mood.
    brows: { y: -30, half: 6.5, weight: 3.6, rest: { y: 1, r: -5 } },
    mouth: { kind: 'lips', y: 36.5, half: 9, depth: 0.8 },
    drop: 3,
    top: -47,
    cheek: 46,
    hat: { y: 0, s: 0.98, earsOver: true }
  },

  axolotl: {
    label: 'Axolotl',
    palette: {
      coat: '#f7b6c8',
      light: '#fdd9e2',
      dark: '#e9688f',
      inner: '#f58aa2',
      nose: '#d0577d',
      brow: '#d0577d',
      mouth: '#c2506f'
    },
    variants: {
      wild: {
        label: 'Wild axolotl',
        palette: {
          coat: '#7a8a5e',
          light: '#a9b78a',
          dark: '#a8506a',
          inner: '#5f6e48',
          nose: '#4a5638',
          brow: '#3f4a30',
          mouth: '#3f4a30'
        }
      }
    },
    ears: {
      // The gills: three fronds a side, which lift and fall the way ears would.
      pivot: [46, 0],
      range: 1.1,
      draw: (p, c, k) =>
        [-34, -6, 22]
          .map((angle, i) => {
            const y = -12 + i * 11
            return (
              `<g transform="rotate(${k * angle} ${k * 44} ${y})">` +
              p.ellipse(k * 62, y, 22, 6.6, c.dark) +
              p.flat(`ellipse cx="${k * 64}" cy="${y - 1.5}" rx="14" ry="2.2"`, '#ffffff', 'opacity="0.22"') +
              '</g>'
            )
          })
          .join('')
    },
    skull: (p, c) =>
      p.path(
        sym(-36, [
          [34, -36, 55, -22, 55, 3],
          [55, 28, 32, 42, 0, 42]
        ]),
        c.coat
      ) +
      blush(p, c.inner, 37, 14, 8.5, 5.5) +
      p.flat('circle cx="-12" cy="-26" r="2"', c.inner, 'opacity="0.6"') +
      p.flat('circle cx="4" cy="-29" r="1.6"', c.inner, 'opacity="0.6"') +
      p.flat('circle cx="14" cy="-24" r="2.2"', c.inner, 'opacity="0.6"'),
    snout: (p, c) => nostrils(p, c.nose, 3, 4, 1.2, 1.6),
    eyes: { x: 28, y: -6, r: 5, kind: 'dot' },
    brows: { y: -18.5, half: 6, weight: 3.2 },
    mouth: { kind: 'lips', y: 13, half: 22, depth: 0.45 },
    top: -36,
    cheek: 54,
    hat: { y: 2, s: 1.06 }
  },

  sloth: {
    label: 'Sloth',
    palette: {
      coat: '#a89070',
      light: '#f0e2c8',
      dark: '#6b5038',
      inner: '#8a7256',
      nose: '#3a2a20',
      brow: '#6b5038',
      lash: '#e6d6ba'
    },
    ears: null,
    skull: (p, c) =>
      p.path(round(48), c.coat) +
      // A shaggy fringe.
      p.path('M-22,-44 L-15,-33 L-9,-43 L-2,-31 L5,-43 L11,-33 L20,-44 Q0,-50 -22,-44 Z', c.inner),
    mask: (p, c) =>
      p.ellipse(0, 3, 38, 33, c.light) +
      p.both((k) => p.ellipse(k * 22, -1, 17, 9, c.dark, `transform="rotate(${k * 24} ${k * 22} -1)"`)),
    snout: (p, c) => nose(p, c.nose, 9, 7, 20),
    eyes: { x: 18, y: -3, r: 4.9, kind: 'sclera', pupil: 0.66 },
    brows: { y: -17, half: 6.5, weight: 3.2, rest: { y: 0, r: -6 } },
    mouth: { kind: 'lips', y: 22.5, half: 10, depth: 0.85 },
    top: -46,
    cheek: 48,
    hat: { y: 0, s: 0.98 }
  },

  platypus: {
    label: 'Platypus',
    palette: { coat: '#8a6850', light: '#a98469', dark: '#5a4232', inner: '#6a4e3c', nose: '#6f8298', brow: '#3f2c20' },
    ears: null,
    skull: (p, c) => p.path(round(48), c.coat),
    over: (p, c) =>
      // The bill, and the shield where it meets her face.
      p.path(
        'M-22,4 C-12,-4 12,-4 22,4 C36,8 41,16 39,23 C36,32 16,34 0,34 C-16,34 -36,32 -39,23 C-41,16 -36,8 -22,4 Z',
        c.nose
      ) +
      p.flat('path d="M-20,7 Q0,-1 20,7 Q0,12 -20,7 Z"', '#ffffff', 'opacity="0.18"') +
      nostrils(p, shade(c.nose, -0.45), 14, 6, 2.2, 1.5),
    eyes: { x: 20, y: -15, r: 4.6, kind: 'dot' },
    brows: { y: -26.5, half: 7, weight: 3.6 },
    mouth: {
      kind: 'beak',
      hinge: [9, 20],
      swing: 0,
      fall: 9,
      lower: (p, c) => p.path('M-30,24 Q0,48 30,24 Z', shade(c.nose, -0.3))
    },
    top: -46,
    cheek: 48,
    hat: { y: 0, s: 0.98 }
  },

  fennec: {
    label: 'Fennec fox',
    palette: { coat: '#f0d3a6', light: '#fffaf0', dark: '#c9a878', inner: '#f3b3c4', nose: '#2f2530', brow: '#a8845a' },
    ears: {
      pivot: [26, -30],
      range: 1.1,
      draw: (p, c, k) =>
        p.path(
          `M${k * 45},-12 C${k * 72},-48 ${k * 62},-84 ${k * 47},-90 C${k * 26},-76 ${k * 12},-56 ${k * 7},-38 Z`,
          c.coat
        ) +
        p.path(
          `M${k * 40},-24 C${k * 60},-50 ${k * 54},-72 ${k * 46},-78 C${k * 32},-66 ${k * 22},-52 ${k * 17},-38 Z`,
          c.inner
        )
    },
    skull: (p, c) =>
      p.path(
        sym(-42, [
          [24, -42, 42, -30, 46, -8],
          [48, 0, 51, 6, 55, 10],
          [44, 22, 28, 40, 0, 44]
        ]),
        c.coat
      ) +
      p.path(
        'M-55,10 C-42,5 -22,0 -10,5 Q0,15 10,5 C22,0 42,5 55,10 C44,22 28,40 0,44 C-28,40 -44,22 -55,10 Z',
        c.light
      ),
    snout: (p, c) => p.ellipse(0, 20, 14, 11, c.light) + nose(p, c.nose, 11, 5.5, 21.5),
    eyes: { x: 18, y: -8, r: 5.4, kind: 'dot' },
    brows: { y: -20.5, half: 7, weight: 3.4 },
    mouth: { kind: 'lips', y: 23.5, half: 6.5, depth: 0.9 },
    top: -42,
    cheek: 47,
    hat: { y: 0, s: 0.94, earsOver: true }
  },

  otter: {
    label: 'Otter',
    palette: { coat: '#8a5f44', light: '#eedbc0', dark: '#63412c', inner: '#4f3020', nose: '#2f2530', brow: '#4a2e1c' },
    ears: {
      pivot: [42, -22],
      range: 1.2,
      draw: (p, c, k) => roundEar(p, k, 45, -24, 9.5, c.dark, c.inner, 4.5)
    },
    skull: (p, c) => p.path(round(50, -44, 44, 0), c.coat),
    snout: (p, c) =>
      p.ellipse(0, 19, 30, 19.5, c.light) +
      nose(p, c.nose, 3, 10, 21) +
      p.flat(
        'path d="M-17,14 h0.1 M-21,19 h0.1 M-14,20 h0.1 M17,14 h0.1 M21,19 h0.1 M14,20 h0.1"',
        'none',
        `stroke="${c.dark}" stroke-width="2.2" stroke-linecap="round" opacity="0.7"`
      ),
    over: (p, c) => whiskers(p, c.light, 17, 27, 20),
    eyes: { x: 20, y: -13, r: 4.5, kind: 'dot' },
    brows: { y: -24.5, half: 7, weight: 3.6 },
    mouth: { kind: 'lips', y: 23.5, half: 9, depth: 0.95 },
    top: -44,
    cheek: 50,
    hat: { y: 0, s: 1 }
  },

  hedgehog: {
    label: 'Hedgehog',
    palette: {
      coat: '#ecd2b0',
      light: '#f8e9d4',
      dark: '#6b4a35',
      inner: '#f3b3c4',
      nose: '#2f2530',
      brow: '#7a583e',
      spine: '#6b4a35'
    },
    back: (p, c) => {
      // A crown of spines: a zigzag round the top of the head, down to her collar at each side.
      let d = ''
      for (let i = 0; i <= 22; i++) {
        const a = Math.PI + (i / 22) * Math.PI
        const r = i % 2 ? 70 : 55
        d += `${i ? 'L' : 'M'}${Math.round(Math.cos(a) * r * 10) / 10},${Math.round((Math.sin(a) * r * 0.98 + 6) * 10) / 10} `
      }
      return p.path(`${d}L62,20 L52,24 L58,38 L-58,38 L-52,24 L-62,20 Z`, c.spine)
    },
    ears: {
      pivot: [32, -24],
      range: 1.2,
      draw: (p, c, k) => roundEar(p, k, 35, -27, 10, c.coat, c.inner, 5.5)
    },
    skull: (p, c) =>
      p.path(
        sym(-38, [
          [24, -38, 42, -26, 42, 0],
          [42, 24, 26, 46, 0, 46]
        ]),
        c.coat
      ) +
      // The spines that fall over her forehead.
      p.path(
        'M-37,-17 L-29,-26 L-23,-18 L-15,-29 L-8,-20 L0,-31 L8,-20 L15,-29 L23,-18 L29,-26 L37,-17 C35,-32 20,-40 0,-40 C-20,-40 -35,-32 -37,-17 Z',
        c.spine
      ) +
      blush(p, c.inner, 28, 14, 7.5, 5),
    snout: (p, c) => p.ellipse(0, 21, 14.5, 12.5, c.light) + nose(p, c.nose, 11.5, 6.5, 23),
    eyes: { x: 17, y: -4, r: 4.7, kind: 'dot' },
    brows: { y: -15, half: 6.5, weight: 3.2 },
    mouth: { kind: 'lips', y: 25.5, half: 6.5, depth: 0.9 },
    top: -42,
    cheek: 43,
    hat: { y: 1, s: 0.92 }
  },

  tapir: {
    label: 'Tapir',
    palette: {
      coat: '#474a59',
      light: '#eef0f5',
      dark: '#2f313c',
      inner: '#eef0f5',
      nose: '#5b6072',
      brow: '#b4b9c9',
      lash: '#b4b9c9',
      mouth: '#23252e'
    },
    ears: {
      pivot: [30, -32],
      range: 1.2,
      draw: (p, c, k) =>
        p.ellipse(k * 36, -41, 12, 15, c.coat, `transform="rotate(${k * 18} ${k * 36} -41)"`) +
        // The white rim along the top of a tapir's ear.
        p.path(`M${k * 30},-53 Q${k * 40},-60 ${k * 48},-48 Q${k * 40},-53 ${k * 30},-53 Z`, c.inner)
    },
    skull: (p, c) => p.path(round(48), c.coat),
    over: (p, c) =>
      p.path('M-13.5,-2 C-15,22 -12,38 0,43 C12,38 15,22 13.5,-2 Z', c.nose) +
      nostrils(p, c.dark, 35.5, 4.2, 1.8, 2.6) +
      p.line('M-9,14 Q0,17 9,14 M-8.5,23 Q0,26 8.5,23', c.dark, 1.6, 'opacity="0.5"'),
    eyes: { x: 23, y: -12, r: 4.9, kind: 'sclera', pupil: 0.62 },
    brows: { y: -24, half: 7, weight: 3.6 },
    mouth: { kind: 'lips', y: 33, half: 18, depth: 0.5 },
    top: -46,
    cheek: 48,
    hat: { y: 0, s: 0.98, earsOver: true }
  },

  chameleon: {
    label: 'Chameleon',
    palette: {
      coat: '#5fbf6a',
      light: '#cdeeb0',
      dark: '#3f9450',
      inner: '#f2c94a',
      nose: '#2f6f3d',
      brow: '#2a6e3a',
      mouth: '#2a6e3a'
    },
    variants: {
      blue: {
        label: 'Blue chameleon',
        palette: {
          coat: '#3fb4c9',
          light: '#c2ecf2',
          dark: '#2585a0',
          inner: '#f2a14a',
          nose: '#1b6076',
          brow: '#1b6076',
          mouth: '#1b6076'
        }
      },
      sunset: {
        label: 'Sunset chameleon',
        palette: {
          coat: '#f0934a',
          light: '#fbe0a8',
          dark: '#c95f2a',
          inner: '#e2483d',
          nose: '#8f3f18',
          brow: '#8f3f18',
          mouth: '#8f3f18'
        }
      }
    },
    ears: null,
    // The casque: the crest at the back of her head.
    back: (p, c) => p.path('M-32,-26 C-26,-70 16,-80 36,-30 Z', c.dark),
    skull: (p, c) =>
      p.path(
        sym(-42, [
          [26, -42, 48, -30, 50, -4],
          [52, 22, 30, 42, 0, 42]
        ]),
        c.coat
      ) +
      p.ellipse(0, 32, 30, 9, c.light) +
      p.flat('circle cx="-4" cy="-34" r="2.6"', c.inner, 'opacity="0.8"') +
      p.flat('circle cx="7" cy="-30" r="2"', c.inner, 'opacity="0.8"') +
      p.flat('circle cx="-40" cy="14" r="2.4"', c.inner, 'opacity="0.8"') +
      p.flat('circle cx="42" cy="12" r="2.8"', c.inner, 'opacity="0.8"') +
      p.flat('circle cx="36" cy="22" r="1.8"', c.inner, 'opacity="0.8"'),
    // The turrets her eyes sit in.
    mask: (p, c) => p.both((k) => p.circle(k * 25, -8, 17.5, c.dark) + p.circle(k * 25, -8, 12.5, c.coat)),
    snout: (p, c) => nostrils(p, c.nose, 8, 3.6, 1.2, 1.7),
    eyes: { x: 25, y: -8, r: 7, kind: 'sclera', pupil: 0.44 },
    brows: { y: -29.5, half: 8, weight: 3.6 },
    mouth: { kind: 'lips', y: 21, half: 24, depth: 0.42 },
    top: -42,
    cheek: 50,
    hat: { y: 0, s: 1 }
  },

  walrus: {
    label: 'Walrus',
    palette: {
      coat: '#a8785a',
      light: '#dfc4a6',
      dark: '#7d5540',
      inner: '#c99a7c',
      nose: '#2f2530',
      brow: '#5a3a28',
      tusk: '#fffaf0'
    },
    ears: null,
    skull: (p, c) =>
      p.path(round(50), c.coat) + p.line('M-13,-34 Q0,-38 13,-34 M-9,-28 Q0,-31 9,-28', c.dark, 2, 'opacity="0.55"'),
    over: (p, c) =>
      p.both((k) => p.path(`M${k * 6.5},22 L${k * 17},22 L${k * 15.5},56 Q${k * 12},63 ${k * 8.5},56 Z`, c.tusk)) +
      p.circle(-13.5, 19, 15.5, c.light) +
      p.circle(13.5, 19, 15.5, c.light) +
      p.ellipse(0, 7, 8.5, 6, c.nose) +
      p.flat('ellipse cx="-2.6" cy="5" rx="2.6" ry="1.4"', '#ffffff', 'opacity="0.35"') +
      p.flat(
        'path d="M-20,14 h0.1 M-12,17 h0.1 M-19,22 h0.1 M-11,25 h0.1 M20,14 h0.1 M12,17 h0.1 M19,22 h0.1 M11,25 h0.1"',
        'none',
        `stroke="${c.dark}" stroke-width="2.6" stroke-linecap="round"`
      ),
    eyes: { x: 20, y: -14, r: 4.5, kind: 'dot' },
    brows: { y: -25.5, half: 7.5, weight: 4 },
    mouth: { kind: 'lips', y: 34, half: 6, depth: 1 },
    top: -46,
    cheek: 50,
    hat: { y: 0, s: 1 }
  }
}
