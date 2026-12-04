/**
 * One icon and colour per kind of thing, used everywhere it appears: the map, lists, kiosks and alerts.
 * Later phases add their layers here (fires, buoys, mesh nodes, airports…).
 */
export interface LayerMeta { label: string; icon: string; color: string; group: 'Earth' | 'Systems' | 'You'; on: boolean }

export const LAYERS: Record<string, LayerMeta> = {
    watches: { label: 'Watches', icon: '⚠', color: '#fde047', group: 'You', on: true },
    places: { label: 'Your places', icon: '●', color: '#60a5fa', group: 'You', on: true },
    quakes: { label: 'Earthquakes', icon: '◉', color: '#f97316', group: 'Earth', on: true },
    storms: { label: 'Tropical storms', icon: '🌀', color: '#a78bfa', group: 'Earth', on: true },
    disasters: { label: 'Disaster alerts (GDACS)', icon: '▲', color: '#ef4444', group: 'Earth', on: true },
    fires: { label: 'Fires', icon: '🔥', color: '#fb7185', group: 'Earth', on: true },
    volcanoes: { label: 'Volcanoes', icon: '🌋', color: '#e11d48', group: 'Earth', on: true },
    eonet: { label: 'Natural events (NASA)', icon: '◆', color: '#2dd4bf', group: 'Earth', on: false },
    buoy: { label: 'Sea buoys', icon: '⚓', color: '#38bdf8', group: 'Earth', on: true },
    airport: { label: 'Airports', icon: '✈', color: '#cbd5e1', group: 'Systems', on: false },
    chokepoint: { label: 'Shipping chokepoints', icon: '⛴', color: '#facc15', group: 'Systems', on: false },
    mesh_meshtastic: { label: 'Meshtastic nodes', icon: '•', color: '#4ade80', group: 'Systems', on: false },
    mesh_meshcore: { label: 'MeshCore nodes', icon: '•', color: '#22d3ee', group: 'Systems', on: false },
};

export const layerMeta = (k: string): LayerMeta => LAYERS[k] ?? { label: k, icon: '•', color: '#94a3b8', group: 'Earth', on: true };

export const WATCH_KIND_ICON: Record<string, string> = {
    quake: '◉', tsunami: '🌊', storm: '🌀', weather_warning: '⚠', space: '☀', sea: '⚓', air: '🌫', fire: '🔥', market: '📈', grid: '⚡', mesh: '📡',
};
export const LEVEL_LABEL = { urgent: 'Urgent', heads_up: 'Heads-up', quiet: 'Logged' } as const;
export const CONFIDENCE_LABEL = { official: 'Official', measured: 'Measured', reported: 'Reported', unconfirmed: 'Unconfirmed' } as const;
