// A reporter's moods, and the small things she does once. All data: adding a mood or a one-off is an
// entry here (engine.js's header says how a pose is written).
//
// MOODS. There is no neutral. Every story sets a mood and the face holds it until the next story sets
// another; "level" is a mood a story asks for, not what she falls back to. Each has:
//   label, when   its name, and the stories it's for (shown in pickers, and for whoever tags stories)
//   pose          where her face sits
//   blink         [min, max] ms between blinks
//   sway          how much her head drifts while she waits (1 is an easy sway; grave moods hold still)
//   glance        [min, max] ms between looks aside (null: she holds your eye)
//   energy        how much her mouth and head move when she speaks (1 is conversational)
//   tics          whether she may flick an ear now and then. Off for the heavy moods: nothing playful
//                 happens on a story about deaths.
//   tint          a suggestion for the frame around her (a border, a bar): 'attention' or null. The
//                 widget reports it; it never colors the face itself.

export const MOODS = {
  level: {
    label: 'Level',
    when: 'Routine reports: markets, weather, schedules, results',
    pose: { eyes: { lid: -0.08 }, mouth: { curve: 0.28 } },
    blink: [2600, 5600],
    sway: 0.8,
    glance: [3500, 8000],
    energy: 1,
    tics: true,
    tint: null
  },
  warm: {
    label: 'Warm',
    when: 'Human interest, good news, community, recoveries',
    pose: {
      head: { r: -2, pitch: 0.6 },
      ears: { r: 6 },
      brows: { y: -1.6, r: -4 },
      eyes: { under: 0.3, lid: -0.04 },
      mouth: { curve: 0.95, open: 0.22 }
    },
    blink: [2400, 5000],
    sway: 1,
    glance: [4000, 9000],
    energy: 1.05,
    tics: true,
    tint: null
  },
  amused: {
    label: 'Amused',
    when: 'Odd news, light items, a joke at nobody’s expense',
    pose: {
      head: { r: 5, turn: 1.5 },
      earL: { r: 8 },
      earR: { r: -4 },
      browL: { y: -3.4, r: -2 },
      browR: { y: 0.4, r: 2 },
      eyes: { under: 0.3 },
      mouth: { curve: 0.72, skew: 0.9, width: -0.08 }
    },
    blink: [2200, 4800],
    sway: 1.1,
    glance: [2600, 6000],
    energy: 1,
    tics: true,
    tint: null
  },
  excited: {
    label: 'Excited',
    when: 'A win, a launch, a record, a breakthrough',
    pose: {
      head: { s: 0.03, pitch: -1.2, y: -1 },
      ears: { r: 14 },
      brows: { y: -4.2, r: -2 },
      eyes: { lid: 0.1, wide: 0.12 },
      mouth: { curve: 0.85, open: 0.5 }
    },
    blink: [1800, 4000],
    sway: 1.3,
    glance: [2600, 5500],
    energy: 1.3,
    tics: true,
    tint: null
  },
  curious: {
    label: 'Curious',
    when: 'Science, discoveries, open questions, explainers',
    pose: {
      head: { r: 8, turn: 2, pitch: -0.5 },
      earL: { r: 12 },
      earR: { r: 2 },
      browL: { y: -4, r: -3 },
      browR: { y: -0.6 },
      eyes: { wide: 0.07 },
      mouth: { curve: 0.12, width: -0.3, open: 0.1 }
    },
    blink: [2400, 5200],
    sway: 0.9,
    glance: [2400, 5200],
    energy: 0.95,
    tics: true,
    tint: null
  },
  surprised: {
    label: 'Surprised',
    when: 'A twist, an upset, an unexpected result',
    pose: {
      head: { pitch: -2, y: -1.2 },
      ears: { r: 16 },
      brows: { y: -6, r: -3 },
      eyes: { lid: 0.14, wide: 0.2 },
      mouth: { curve: -0.05, open: 0.62, width: -0.42 }
    },
    blink: [3200, 6500],
    sway: 0.6,
    glance: null,
    energy: 1.1,
    tics: false,
    tint: null
  },
  concerned: {
    label: 'Concerned',
    when: 'Warnings, health scares, shortages, a worsening situation',
    pose: {
      head: { r: 3, pitch: 1 },
      ears: { r: -8 },
      brows: { y: -1.4, r: -13 },
      eyes: { lid: -0.1 },
      mouth: { curve: -0.4, width: -0.14 }
    },
    blink: [2600, 5200],
    sway: 0.5,
    glance: [5000, 10000],
    energy: 0.9,
    tics: false,
    tint: null
  },
  skeptical: {
    label: 'Skeptical',
    when: 'Disputed claims, spin, numbers that don’t add up',
    pose: {
      head: { r: 4, turn: 2 },
      earL: { r: 2 },
      earR: { r: -10 },
      browL: { y: -5, r: -2 },
      browR: { y: 2, r: 11 },
      eyeL: { wide: 0.04 },
      eyeR: { lid: -0.46, under: 0.2 },
      mouth: { curve: -0.06, skew: 0.75, width: -0.18 }
    },
    blink: [3200, 6500],
    sway: 0.5,
    glance: [4500, 9000],
    energy: 0.9,
    tics: true,
    tint: null
  },
  stern: {
    label: 'Stern',
    when: 'Accountability, crime, rulings, broken promises',
    pose: {
      head: { pitch: 1.6 },
      ears: { r: -5 },
      brows: { y: 2.6, r: 13 },
      eyes: { lid: -0.3 },
      mouth: { curve: -0.32, width: -0.08 }
    },
    blink: [3400, 7000],
    sway: 0.3,
    glance: null,
    energy: 0.9,
    tics: false,
    tint: null
  },
  grave: {
    label: 'Grave',
    when: 'Deaths, disasters, war, anything where people are suffering',
    pose: {
      head: { pitch: 2.4, y: 1.4 },
      ears: { r: -15 },
      brows: { y: 1, r: -9 },
      eyes: { lid: -0.38 },
      mouth: { curve: -0.26, width: -0.2 }
    },
    blink: [3600, 7500],
    sway: 0.2,
    glance: null,
    energy: 0.72,
    tics: false,
    tint: null
  },
  urgent: {
    label: 'Urgent',
    when: 'Breaking and developing stories, live updates, alerts',
    pose: {
      head: { s: 0.04, pitch: -0.4 },
      ears: { r: 12 },
      brows: { y: -2.6, r: 7 },
      eyes: { lid: 0.1, wide: 0.1 },
      mouth: { curve: -0.1, open: 0.2, width: -0.1 }
    },
    blink: [1600, 3600],
    sway: 0.4,
    glance: null,
    energy: 1.25,
    tics: false,
    tint: 'attention'
  }
}

// ONE-OFFS play once over the mood and let go: { duration ms, keys: [[0–1, pose, ease], …] }. Keys left
// out of a pose are 0, so one that starts and ends with {} returns exactly to the mood. flip: true
// plays it mirrored half the time. calm: false means it's skipped with reduced motion.
export const ONE_OFFS = {
  blink: {
    label: 'Blink',
    about: 'A blink (she blinks on her own too).',
    duration: 180,
    keys: [
      [0, {}],
      [0.38, { eyes: { lid: -1 }, brows: { y: 0.8 } }, 'in'],
      [1, {}, 'out']
    ]
  },
  nod: {
    label: 'Nod',
    about: 'Agreement, or "that’s confirmed": one nod.',
    duration: 620,
    keys: [
      [0, {}],
      [0.14, { head: { pitch: -1.2, y: -0.6 } }, 'out'],
      [0.44, { head: { pitch: 5, y: 2.4 }, eyes: { lid: -0.5 }, ears: { r: -4 } }],
      [0.8, { head: { pitch: -0.4 } }],
      [1, {}]
    ]
  },
  shake: {
    label: 'Shake',
    about: 'No, or disbelief: a shake of the head.',
    duration: 780,
    keys: [
      [0, {}],
      [0.16, { head: { turn: -7, x: -2.4, r: -2 }, eyes: { lid: -0.25 } }, 'out'],
      [0.4, { head: { turn: 6, x: 2, r: 2 }, eyes: { lid: -0.25 } }],
      [0.64, { head: { turn: -4, x: -1.2, r: -1 } }],
      [0.84, { head: { turn: 1.4 } }],
      [1, {}]
    ]
  },
  emphasize: {
    label: 'Emphasize',
    about: 'Lands a word: the brows jump and the head dips. Fire it on the key fact of a sentence.',
    duration: 420,
    keys: [
      [0, {}],
      [0.25, { brows: { y: -3.4 }, head: { pitch: 2, y: 1 }, eyes: { wide: 0.06 }, ears: { r: 5 } }, 'out'],
      [1, {}]
    ]
  },
  glance: {
    label: 'Glance aside',
    about: 'Looks toward the text or picture beside her, and back (either side).',
    duration: 1300,
    flip: true,
    keys: [
      [0, {}],
      [0.16, { look: { x: 1 }, head: { turn: 4, r: 1.5 } }, 'out'],
      [0.72, { look: { x: 1 }, head: { turn: 4, r: 1.5 } }],
      [1, {}]
    ]
  },
  earFlick: {
    label: 'Ear flick',
    about: 'One ear flicks (she does this on her own in lighter moods; either ear).',
    duration: 420,
    flip: true,
    keys: [
      [0, {}],
      [0.22, { earL: { r: 16 } }, 'out'],
      [0.5, { earL: { r: -5 } }],
      [0.76, { earL: { r: 2 } }],
      [1, {}]
    ]
  },
  startle: {
    label: 'Startle',
    about: 'A start, for news that just broke: head back, ears up, eyes wide.',
    duration: 560,
    calm: false,
    keys: [
      [0, {}],
      [
        0.18,
        { head: { pitch: -3, y: -2, s: 0.05 }, ears: { r: 18 }, brows: { y: -5 }, eyes: { wide: 0.2, lid: 0.1 } },
        'out'
      ],
      [0.6, { ears: { r: -3 }, head: { pitch: 0.5 } }],
      [1, {}]
    ]
  },
  wince: {
    label: 'Wince',
    about: 'A flinch at a hard number: eyes shut, ears back, then composure.',
    duration: 880,
    keys: [
      [0, {}],
      [
        0.14,
        {
          eyes: { lid: -0.95 },
          brows: { y: 2.4, r: 6 },
          ears: { r: -16 },
          head: { pitch: -1.4, s: -0.03 },
          mouth: { curve: -0.5, width: -0.2 }
        },
        'out'
      ],
      [
        0.44,
        { eyes: { lid: -0.8 }, brows: { y: 2, r: 4 }, ears: { r: -12 }, head: { pitch: -0.8 }, mouth: { curve: -0.4 } }
      ],
      [1, {}]
    ]
  },
  handOver: {
    label: 'Hand over',
    about: 'Turns to the side as she passes to another reporter or a clip (either side).',
    duration: 1500,
    flip: true,
    keys: [
      [0, {}],
      [0.2, { head: { turn: 7, r: 3, x: 1.5 }, look: { x: 1 }, brows: { y: -1.5 } }, 'out'],
      [0.75, { head: { turn: 7, r: 3, x: 1.5 }, look: { x: 1 } }],
      [1, {}]
    ]
  },
  signOff: {
    label: 'Sign off',
    about: 'The end of her segment: a slow nod with eyes closing, then she looks back up.',
    duration: 1300,
    keys: [
      [0, {}],
      [0.3, { head: { pitch: 5, y: 2.6 }, eyes: { lid: -1 }, ears: { r: -5 } }],
      [0.5, { head: { pitch: 5, y: 2.6 }, eyes: { lid: -1 }, ears: { r: -5 } }],
      [0.8, { head: { pitch: -0.6 }, brows: { y: -1.2 } }],
      [1, {}]
    ]
  }
}

export const MOOD_NAMES = Object.keys(MOODS)
