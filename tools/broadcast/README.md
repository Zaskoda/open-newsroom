# Looking at the backdrops

Two things here let you see what Fable saw while making this, in the real app.

## 1. The gallery page (`src/pages/BackdropGallery.vue`)

A page that draws the whole library live. Give it a route (for instance `/admin/backdrops`); it needs no props.

- **Try it**: one backdrop with every input (place, edition, season, weather, date, today's events, heavy news), a
  list of what is up and why, and the chooser: type a speaker and topics and see which place it picks and how each
  label was read. Use this to test your real topic and holiday names before they go on air.
- **Places**, **Weather**, **Calendar**: contact sheets. The calendar sheet finds each prop's day by walking the
  year, so a new entry in `DECORATIONS` appears by itself.

It is also a reasonable admin preview as it stands.

## 2. The screenshots (`tools/shoot.mjs`, `tools/scenarios.json`)

`scenarios.json` lists every picture Fable checked, each with one line saying what to look for. `shoot.mjs` takes
them all:

```sh
BASE=http://localhost:8000 BROADCAST='/kiosk/broadcast?id=7' GALLERY=/admin/backdrops node tools/shoot.mjs screenshots/backdrops
```

The on-air scenarios use the player's own check parameters, which work in the real app:

| Parameter | Does |
|---|---|
| `line=N` | start at line N |
| `at=0.5` | hold that line half-way through (no sound, no advancing): always use it for a screenshot |
| `set=`, `season=` | another edition's light, another season |
| `place=`, `weather=` | a backdrop and its weather by hand |
| `date=2026-12-24` | props as on that day |
| `events=Diwali,Perseids` | today's named events (holidays that move, sky events) |

The line numbers in `scenarios.json` are for edition 7 (the sample). For another edition, pick any anchor line,
any toss, and any reporter line; the parameters do the rest.

## What to check in every picture

1. **Nothing important is behind a face.** Props sit left of the anchor or between her head and the picture.
2. **The top bar and the captions are readable** over the place (pale walls and bright skies are the risk).
3. **Night glows are soft.** A hard-edged disc of light means a gradient did not resolve.
4. **Outdoors has a sky at morning and evening.** A flat pink or flat blue sky means the shade is not blending
   with what is under it (an ancestor of the place's SVG has become its own stacking context).
5. **Indoors, weather stays inside the window.**
6. **Heavy news is quiet**: no fireworks, nothing drifting.
7. **No errors** in the console (the script prints them).

## What a picture cannot tell you

Movement. Rain, snow, fog, wind, the lightning flash, fireworks, the coffee's steam and the cross-fade between
places were only ever seen as still frames. Watch an edition through, and try `?weather=storm` and
`?date=2026-12-31&set=evening` live, on the kiosk's own hardware if you can.
