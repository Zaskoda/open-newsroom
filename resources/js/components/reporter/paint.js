// Drawing helpers for the soft, shaded style: no outlines, and every fill is a gentle gradient, lighter
// at the upper left and deeper at the lower right. A Painter builds SVG markup as text and collects the
// gradients its fills need.

const parse = (color) => [1, 3, 5].map((i) => parseInt(color.slice(i, i + 2), 16))
/** A color made lighter (amount 0…1) or darker (0…-1). */
export function shade(color, amount) {
  const mix = (v) => Math.round(amount > 0 ? v + (255 - v) * amount : v * (1 + amount))
  return `#${parse(color)
    .map((v) => mix(v).toString(16).padStart(2, '0'))
    .join('')}`
}
const isHex = (color) => /^#[0-9a-f]{6}$/i.test(color)

export class Painter {
  /** @param {string} prefix makes this face's gradient ids its own (several faces share a page) */
  constructor(prefix) {
    this.prefix = prefix
    this.gradients = new Map()
  }

  /** A fill for a color: a gradient of it (one per color, reused), or the color itself if it isn't #rrggbb. */
  fill(color) {
    if (!isHex(color)) return color
    const key = color.toLowerCase()
    if (!this.gradients.has(key)) this.gradients.set(key, `${this.prefix}-g${this.gradients.size}`)
    return `url(#${this.gradients.get(key)})`
  }

  /** The <linearGradient> elements for every fill used so far. */
  defs() {
    let out = ''
    for (const [color, id] of this.gradients) {
      out += `<linearGradient id="${id}" x1="0.15" y1="0" x2="0.75" y2="1"><stop offset="0" stop-color="${shade(color, 0.2)}"/><stop offset="1" stop-color="${shade(color, -0.15)}"/></linearGradient>`
    }
    return out
  }

  path(d, color, extra = '') {
    return `<path d="${d}" fill="${this.fill(color)}" ${extra}/>`
  }
  circle(cx, cy, r, color, extra = '') {
    return `<circle cx="${cx}" cy="${cy}" r="${r}" fill="${this.fill(color)}" ${extra}/>`
  }
  ellipse(cx, cy, rx, ry, color, extra = '') {
    return `<ellipse cx="${cx}" cy="${cy}" rx="${rx}" ry="${ry}" fill="${this.fill(color)}" ${extra}/>`
  }
  rect(x, y, w, h, r, color, extra = '') {
    return `<rect x="${x}" y="${y}" width="${w}" height="${h}" rx="${r}" fill="${this.fill(color)}" ${extra}/>`
  }
  /** A flat fill, no gradient: for small details, shadows and highlights. */
  flat(shape, color, extra = '') {
    return `<${shape} fill="${color}" ${extra}/>`
  }
  /** A line with round ends. */
  line(d, color, width = 3, extra = '') {
    return `<path d="${d}" fill="none" stroke="${color}" stroke-width="${width}" stroke-linecap="round" stroke-linejoin="round" ${extra}/>`
  }
  /** The same thing on both sides: draw(-1) for her right (the reader's left), draw(1) for the other. */
  both(draw) {
    return draw(-1) + draw(1)
  }
}
