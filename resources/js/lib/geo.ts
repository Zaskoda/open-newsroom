/**
 * Country outlines for small world maps: equirectangular (x = lon + 180, y = 90 − lat on a
 * 360 × 180 grid), with lines broken where a polygon wraps around the date line.
 */
import { feature } from 'topojson-client';
import countries from 'world-atlas/countries-110m.json';

export const X = (lon: number) => lon + 180;
export const Y = (lat: number) => 90 - lat;

function pathOf(geometry: any): string {
    let d = '';
    const ring = (pts: number[][]) => {
        pts.forEach(([lon, lat], i) => {
            const jump = i > 0 && Math.abs(lon - pts[i - 1][0]) > 180;
            d += `${i === 0 || jump ? 'M' : 'L'}${X(lon).toFixed(1)} ${Y(lat).toFixed(1)}`;
        });
        d += 'Z';
    };
    const polys = geometry.type === 'Polygon' ? [geometry.coordinates] : geometry.coordinates;
    polys.forEach((p: number[][][]) => p.forEach(ring));
    return d;
}

/** [{name, d, cx, cy}] — cx/cy: a rough label point (bounding-box centre of the largest polygon). */
export const COUNTRIES: { name: string; d: string; cx: number; cy: number }[] = (() => {
    const fc = feature(countries as any, (countries as any).objects.countries) as any;
    return fc.features.filter((f: any) => f.geometry && f.properties.name !== 'Antarctica').map((f: any) => {
        const polys = f.geometry.type === 'Polygon' ? [f.geometry.coordinates] : f.geometry.coordinates;
        const big = polys.reduce((a: any, p: any) => (p[0].length > a[0].length ? p : a), polys[0])[0] as number[][];
        const lons = big.map((p) => p[0]), lats = big.map((p) => p[1]);
        return { name: f.properties.name, d: pathOf(f.geometry), cx: X((Math.min(...lons) + Math.max(...lons)) / 2), cy: Y((Math.min(...lats) + Math.max(...lats)) / 2) };
    });
})();
