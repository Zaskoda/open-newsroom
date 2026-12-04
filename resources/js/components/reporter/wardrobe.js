// What a reporter wears. Clothes are drawn once and fit every animal, because every animal has the same
// shoulders. Three kinds of thing:
//   OUTFITS   one at a time: what's on her shoulders. Each has a `color` (the garment) and may use an
//             `accent` (a tie, a scarf, a trim).
//   HATS      one at a time, on her head, fitted to the animal (animals.js says how each wears a hat).
//   EXTRAS    any number, over everything: a headset, glasses.
// Each entry: { label, when: a story it suits, color/accent: its defaults, draw(p, o) }. p is a Painter
// (paint.js). For outfits o is { color, accent, neck: the neck's color } and draw returns
// { behind, front }: `behind` goes behind the head (a hood), `front` is the shoulders.

import { shade } from './paint'

/** The shoulders every outfit is cut from: they leave the bottom of the picture. */
const SHOULDERS = 'M-68,116 C-68,76 -36,60 0,60 C36,60 68,76 68,116 Z'
const neckline = (p, o, depth = 14) =>
  p.path(`M-17,60 Q0,${60 + depth * 1.5} 17,60 Q0,${55} -17,60 Z`, shade(o.neck, -0.1))
const lapels = (p, color) =>
  p.path('M-18,60 L-31,71 L-5,105 L0,98 Z', shade(color, 0.14)) +
  p.path('M18,60 L31,71 L5,105 L0,98 Z', shade(color, 0.14))
const shirtFront = (p, color = '#ffffff') => p.path('M-18,60 L0,99 L18,60 Z', color)

export const OUTFITS = {
  sweater: {
    label: 'Sweater',
    when: 'Everyday',
    color: '#4c8a9a',
    draw: (p, o) => ({
      front:
        p.path(SHOULDERS, o.color) +
        p.path('M-21,60 Q0,77 21,60 Q0,67 -21,60 Z', shade(o.color, -0.28)) +
        p.line('M-40,96 L-40,116 M40,96 L40,116', shade(o.color, -0.25), 2)
    })
  },
  tee: {
    label: 'T-shirt',
    when: 'Casual desks, summer',
    color: '#e9695c',
    draw: (p, o) => ({ front: p.path(SHOULDERS, o.color) + neckline(p, o) })
  },
  hoodie: {
    label: 'Hoodie',
    when: 'Tech, culture, gaming',
    color: '#6c5a9a',
    draw: (p, o) => ({
      front:
        p.ellipse(0, 55, 47, 21, shade(o.color, -0.2)) +
        p.path(SHOULDERS, o.color) +
        p.path('M-19,60 Q0,84 19,60 Q0,70 -19,60 Z', shade(o.neck, -0.1)) +
        p.line('M-9,75 L-10,94 M9,75 L10,94', '#f2f2f2', 2.6) +
        p.line('M-26,104 Q0,112 26,104', shade(o.color, -0.25), 2)
    })
  },
  suit: {
    label: 'Suit and tie',
    when: 'Finance, politics, the anchor desk',
    color: '#27365a',
    accent: '#d6455d',
    draw: (p, o) => ({
      front:
        p.path(SHOULDERS, o.color) +
        shirtFront(p) +
        p.path('M-5.5,66 L5.5,66 L7.5,97 L0,107 L-7.5,97 Z', o.accent) +
        p.path('M-6.5,61 L6.5,61 L4.5,70 L-4.5,70 Z', shade(o.accent, -0.18)) +
        lapels(p, o.color)
    })
  },
  bowtie: {
    label: 'Bow tie',
    when: 'Awards, galas, a formal occasion',
    color: '#1e1e26',
    accent: '#c9483b',
    draw: (p, o) => ({
      front:
        p.path(SHOULDERS, o.color) +
        shirtFront(p) +
        lapels(p, o.color) +
        p.path('M-14,62 L0,69.5 L-14,78 Z', o.accent) +
        p.path('M14,62 L0,69.5 L14,78 Z', o.accent) +
        p.circle(0, 69.8, 3.6, shade(o.accent, -0.2))
    })
  },
  blazer: {
    label: 'Blazer',
    when: 'World, business, a smart everyday',
    color: '#5a4a6e',
    accent: '#e9e4f2',
    draw: (p, o) => ({ front: p.path(SHOULDERS, o.color) + shirtFront(p, o.accent) + lapels(p, o.color) })
  },
  labcoat: {
    label: 'Lab coat',
    when: 'Science, health, medicine',
    color: '#eef1f5',
    accent: '#5aa7d8',
    draw: (p, o) => ({
      front:
        p.path(SHOULDERS, o.color) +
        shirtFront(p, o.accent) +
        lapels(p, o.color) +
        p.rect(24, 92, 18, 22, 2, shade(o.color, -0.08)) +
        p.flat('rect x="29" y="86" width="3" height="12" rx="1.5"', '#3f6fb5') +
        p.flat('rect x="35" y="88" width="3" height="10" rx="1.5"', '#d6455d')
    })
  },
  raincoat: {
    label: 'Raincoat',
    when: 'Rain, storms, floods',
    color: '#ffcf3f',
    draw: (p, o) => ({
      behind:
        p.circle(0, -4, 64, o.color) + p.flat('circle cx="0" cy="-4" r="55"', shade(o.color, -0.3), 'opacity="0.55"'),
      front:
        p.path(SHOULDERS, o.color) +
        p.path('M-25,60 L0,83 L25,60 L31,72 L0,97 L-31,72 Z', shade(o.color, -0.13)) +
        p.circle(0, 104, 3.2, shade(o.color, -0.4)) +
        p.line('M-11,74 L-13,90 M11,74 L13,90', shade(o.color, -0.35), 2.2)
    })
  },
  winter: {
    label: 'Coat and scarf',
    when: 'Cold snaps, snow',
    color: '#4b5a7a',
    accent: '#d6455d',
    draw: (p, o) => ({
      front:
        p.path(SHOULDERS, o.color) +
        p.path('M-18,60 L0,92 L18,60 Z', shade(o.color, -0.25)) +
        p.rect(-28, 47, 56, 20, 10, o.accent) +
        p.path('M6,62 L22,62 L24,102 L9,102 Z', o.accent) +
        p.line('M12,93 L22,93 M11,86 L21,86', shade(o.accent, -0.3), 2)
    })
  },
  jersey: {
    label: 'Jersey',
    when: 'Sport',
    color: '#2f7d55',
    accent: '#ffffff',
    draw: (p, o) => ({
      front:
        p.path(SHOULDERS, o.color) +
        p.path('M-17,60 L0,79 L17,60 L11,60 L0,71 L-11,60 Z', o.accent) +
        p.both((k) =>
          p.path(
            `M${k * 68},116 C${k * 68},98 ${k * 61},86 ${k * 52},77 L${k * 42},83 C${k * 48},92 ${k * 50},102 ${k * 50},116 Z`,
            o.accent
          )
        ) +
        `<text x="0" y="108" font-size="22" font-weight="800" text-anchor="middle" fill="${o.accent}" font-family="Arial, Helvetica, sans-serif">8</text>`
    })
  },
  vest: {
    label: 'Press vest',
    when: 'Reporting from the field',
    color: '#2f5f9e',
    accent: '#dfe6f2',
    draw: (p, o) => ({
      front:
        p.path(SHOULDERS, o.accent) +
        neckline(p, o) +
        p.path('M-45,69 L-15,62 L-5,116 L-58,116 Z', o.color) +
        p.path('M45,69 L15,62 L5,116 L58,116 Z', o.color) +
        p.flat('rect x="15" y="83" width="33" height="13" rx="2"', '#ffffff') +
        `<text x="31.5" y="93" font-size="9" font-weight="800" text-anchor="middle" fill="${o.color}" font-family="Arial, Helvetica, sans-serif">PRESS</text>`
    })
  }
}

// HATS are drawn for a head whose top is at y = -46 and which is 96 wide; an animal's own fit (shift
// and scale) is applied around them.
export const HATS = {
  beanie: {
    label: 'Beanie',
    when: 'Cold snaps, snow',
    color: '#d6455d',
    draw: (p, color) =>
      p.path('M-46,-27 C-50,-70 50,-70 46,-27 Z', color) +
      p.rect(-49, -37, 98, 15, 7.5, shade(color, -0.2)) +
      p.circle(0, -63, 9.5, shade(color, 0.3))
  },
  cap: {
    label: 'Cap',
    when: 'Sport, outdoors',
    color: '#2f7d55',
    draw: (p, color) =>
      p.path('M-45,-28 C-48,-66 48,-66 45,-28 Z', color) +
      p.path('M-47,-31 Q0,-41 47,-31 Q32,-18 0,-18 Q-32,-18 -47,-31 Z', shade(color, -0.25)) +
      p.circle(0, -59, 3.4, shade(color, -0.25))
  },
  hardhat: {
    label: 'Hard hat',
    when: 'Construction, industry, infrastructure',
    color: '#ffcf3f',
    draw: (p, color) =>
      p.path('M-46,-30 C-49,-70 49,-70 46,-30 Z', color) +
      p.rect(-6, -66, 12, 30, 6, shade(color, 0.25)) +
      p.rect(-56, -36, 112, 10.5, 5, shade(color, -0.14))
  }
}

export const EXTRAS = {
  headset: {
    label: 'Headset',
    when: 'Live coverage, breaking news, the studio',
    color: '#2b2b33',
    /**
     * @param fit { cheek, top }: how wide the head is at ear height, and where its top is
     * @returns {{ band, cups }} the band over the head, and the ear cups and microphone. They're drawn
     *   separately so the band can go behind a head whose eyes are on top (a frog).
     */
    draw: (p, color, fit) => {
      const w = fit.cheek + 1
      const top = fit.top - 5
      return {
        band: `<path d="M${-w},2 C${-w - 2},${top - 16} ${w + 2},${top - 16} ${w},2" fill="none" stroke="${color}" stroke-width="6" stroke-linecap="round"/>`,
        cups:
          p.rect(-w - 9, -11, 17, 28, 7, color) +
          p.rect(w - 8, -11, 17, 28, 7, color) +
          p.line(`M${-w - 1},17 Q${-w + 4},37 ${-w + 28},35`, color, 3.6) +
          p.rect(-w + 25, 30, 13, 9.5, 4.7, shade(color, 0.25))
      }
    }
  },
  glasses: {
    label: 'Glasses',
    when: 'Science, analysis, a bookish reporter',
    color: '#2e2330',
    /** @param fit { x, y, r }: the reader's-right eye, and its size */
    draw: (p, color, fit) => {
      const r = Math.max(10.5, fit.r + 6)
      return (
        `<g fill="rgba(255,255,255,0.16)" stroke="${color}" stroke-width="3">` +
        `<circle cx="${-fit.x}" cy="${fit.y}" r="${r}"/><circle cx="${fit.x}" cy="${fit.y}" r="${r}"/>` +
        `<path d="M${-fit.x + r},${fit.y} Q0,${fit.y - 4} ${fit.x - r},${fit.y}" fill="none"/></g>`
      )
    }
  }
}

export const OUTFIT_NAMES = Object.keys(OUTFITS)
export const HAT_NAMES = Object.keys(HATS)
export const EXTRA_NAMES = Object.keys(EXTRAS)
