<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('newsroom.name'),   // the pack's newsroom name (composables/useNewsroom)
            // how pages name home (Support\Home; composables/useNewsroom): the place, its local-news label and region, its zone
            'machines' => config('newsroom.machines'),   // where things run, for the words pages use
            'menuLinks' => config('newsroom.links'),      // extra links in the menus and extra screens
            'homeNames' => fn () => ['name' => \App\Support\Home::name(), 'local' => \App\Support\Home::local(),
                'region' => \App\Support\Home::region(), 'slide' => \App\Services\Narrator::slides()['local'], 'tz' => \App\Support\Home::tz()],
            // the reporters' and the analyst's faces (their saved avatars), for every page that shows one
            'faces' => fn () => collect(\App\Support\Cast::all())->map(fn ($m) => ['key' => $m['key'], 'name' => $m['name'], 'role' => $m['role'],
                'avatars' => $m['avatars'] ?? []])->all(),
            // the Shows section's tabs (AppLayout): every show in the registry, then the recordings made of several
            'showTabs' => fn () => [...collect(config('shows.shows') ?: [])->map(fn ($s, $k) => ['key' => $k, 'short' => $s['short'] ?? ($s['title'] ?? $k)])->values()->all(),
                ...collect(config('shows.recordings') ?: [])->map(fn ($r, $k) => ['key' => $k, 'short' => $r['title'] ?? $k])->values()->all()],
            'auth' => [
                'user' => $request->user(),
            ],
        ];
    }
}
