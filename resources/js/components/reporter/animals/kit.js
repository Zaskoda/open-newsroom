// Shapes that many heads share. Everything takes the Painter (p) first, like the art in the animal files.

/**
 * A path that's the same on both sides, written once: down the reader's right side from the top of the
 * head (0, top) to the chin (the last point, at x = 0), and mirrored back up the left.
 * @param {number} top
 * @param {number[][]} side each step is [x, y] (a straight line) or [c1x, c1y, c2x, c2y, x, y] (a curve)
 */
export function sym(top, side) {
  const points = [[0, top]]
  let d = `M0,${top}`
  for (const step of side) {
    d +=
      step.length === 2
        ? ` L${step[0]},${step[1]}`
        : ` C${step[0]},${step[1]} ${step[2]},${step[3]} ${step[4]},${step[5]}`
    points.push(step.slice(-2))
  }
  for (let i = side.length - 1; i >= 0; i--) {
    const step = side[i]
    const [x, y] = points[i]
    d += step.length === 2 ? ` L${-x},${y}` : ` C${-step[2]},${step[3]} ${-step[0]},${step[1]} ${-x},${y}`
  }
  return `${d} Z`
}

/** A round head: `w` to each side, from `top` to `bottom`, widest at `mid`. */
export function round(w = 50, top = -46, bottom = 44, mid = -2) {
  return sym(top, [
    [w * 0.6, top, w, top + 16, w, mid],
    [w, bottom - 16, w * 0.6, bottom, 0, bottom]
  ])
}

/** A soft nose with a glint, `w` to each side, its top edge at y; `to` draws the line down to the mouth. */
export function nose(p, color, y, w = 8.5, to = null) {
  const h = w * 1.1
  return (
    p.path(
      `M${-w},${y} Q0,${y - w * 0.47} ${w},${y} Q${w},${y + h * 0.7} 0,${y + h} Q${-w},${y + h * 0.7} ${-w},${y} Z`,
      color
    ) +
    p.flat(
      `ellipse cx="${-w * 0.3}" cy="${y + w * 0.1}" rx="${w * 0.3}" ry="${w * 0.16}"`,
      '#ffffff',
      'opacity="0.35"'
    ) +
    (to === null ? '' : p.line(`M0,${y + h} L0,${to}`, color, 2.2))
  )
}

/** Two nostrils, `dx` to each side of the middle, leaning outward by `lean` degrees. */
export function nostrils(p, color, y, dx, rx = 2.6, ry = 3.8, lean = 0) {
  return p.both((k) =>
    p.flat(
      `ellipse cx="${k * dx}" cy="${y}" rx="${rx}" ry="${ry}" transform="rotate(${k * lean} ${k * dx} ${y})"`,
      color
    )
  )
}

/** Whiskers: two a side, starting `x` out from the middle. */
export function whiskers(p, color, y = 16, x = 22, length = 21) {
  return p.line(
    p.both((k) => `M${k * x},${y} L${k * (x + length)},${y - 5} M${k * x},${y + 5} L${k * (x + length)},${y + 9} `),
    color,
    1.6,
    'opacity="0.7"'
  )
}

/** A round ear at (x, y) for ears.draw: the ear in `color`, its inside in `inner`. */
export function roundEar(p, k, x, y, r, color, inner, innerR = r * 0.55) {
  return p.circle(k * x, y, r, color) + (inner ? p.circle(k * x, y + 1, innerR, inner) : '')
}

/** A pointed ear: from the outer root, up to the tip and down to the inner root, and the same again inside. */
export function pointEar(p, k, color, inner, [ox, oy, tx, ty, ix, iy], bulge = 6) {
  const shape = (s) => {
    // s shrinks the ear toward a point a little above the middle of its base
    const cx = (ox + ix) / 2
    const cy = (oy + iy) / 2 - 2
    const at = (x, y) => `${k * (cx + (x - cx) * s)},${cy + (y - cy) * s}`
    return `M${at(ox, oy)} Q${at(ox + bulge, (oy + ty) / 2)} ${at(tx, ty)} Q${at((tx + ix) / 2 - bulge, (ty + iy) / 2 - 2)} ${at(ix, iy)} Z`
  }
  return p.path(shape(1), color) + (inner ? p.path(shape(0.62), inner) : '')
}

/** A leaf-shaped ear held out sideways from (x, y), `length` long. */
export function sideEar(p, k, x, y, length, color, inner) {
  const leaf = (l, t) =>
    `M${k * x},${y - t * 0.6} C${k * (x + l * 0.45)},${y - t * 1.7} ${k * (x + l * 0.9)},${y - t} ${k * (x + l)},${y + 1} C${k * (x + l * 0.75)},${y + t * 1.25} ${k * (x + l * 0.35)},${y + t} ${k * x},${y + t * 0.7} Z`
  return p.path(leaf(length, 9), color) + (inner ? p.path(leaf(length * 0.78, 5), inner) : '')
}

/** A flush of color on each cheek. */
export function blush(p, color, x, y, rx = 8, ry = 5) {
  return p.both((k) => p.flat(`ellipse cx="${k * x}" cy="${y}" rx="${rx}" ry="${ry}"`, color, 'opacity="0.45"'))
}

/** A ring of round tufts (a mane, wool): `count` circles of radius r on an ellipse about (0, cy). */
export function tufts(p, color, count, rx, ry, cy, r) {
  let out = ''
  for (let i = 0; i < count; i++) {
    const a = (i / count) * 2 * Math.PI + 0.2
    out += p.circle(Math.round(Math.cos(a) * rx * 10) / 10, Math.round((Math.sin(a) * ry + cy) * 10) / 10, r, color)
  }
  return out
}
