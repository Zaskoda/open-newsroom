<?php

namespace Tests\Feature;

use App\Http\Controllers\ShowsController;
use App\Models\Broadcast;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The Shows section, the screens and the Studio galleries render, empty and with editions of every show. */
class ShowsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::fake();   // the Voice studio's list (Narrator::availableVoices): no network in tests
    }

    private const PAGES = ['/shows', '/shows?show=news', '/shows?show=places', '/shows?show=long-way', '/shows?show=hourly', '/shows?show=tour', '/shows?show=nonsense',
        '/screens/broadcast', '/kiosk/broadcast', '/studio/faces', '/studio/voices', '/broadcasts.json'];

    public function test_pages_render_with_no_broadcasts(): void
    {
        foreach (self::PAGES as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/broadcasts')->assertRedirect('/shows');
        $this->get('/shows/1')->assertNotFound();
        $this->get('/shows/1/watch')->assertNotFound();
    }

    public function test_pages_render_with_every_show(): void
    {
        [$news, $places, $longWay, $hourly] = $this->seedShows();
        foreach (self::PAGES as $url) {
            $this->get($url)->assertOk();
        }
        foreach ([$news, $places, $longWay, $hourly] as $b) {
            $this->get("/shows/{$b->id}")->assertOk();
            $this->get("/shows/{$b->id}/watch")->assertOk();
        }
        $this->get("/shows/{$places->id}/watch?then={$longWay->id}&record=1")->assertOk();
        $this->get("/shows/{$news->id}/watch?from=markets")->assertOk();
        $this->get('/kiosk/broadcast?record=1&id='.$news->id)->assertOk();
        $this->get('/screens/broadcast?id='.$news->id)->assertOk();
        $this->get('/shows/demo?demo=1')->assertOk();
        $this->get('/shows/demo/play-hourly?demo=1')->assertOk();
        $this->get('/shows/demo')->assertNotFound();   // fixtures only locally, or when asked for
    }

    public function test_the_list_and_the_links_between_shows(): void
    {
        [$news, $places, $longWay] = $this->seedShows();
        $rows = ShowsController::rows(collect([$news->fresh()]));
        $this->assertSame(['Iran denies the strike', 'Markets slide'], array_column($rows[0]['headlines'], 'title'));
        $this->assertSame($places->id, $rows[0]['children'][0]['id']);
        $this->assertSame('Avery Eyrie', $rows[0]['presenter']['name']);
        $this->assertTrue(ShowsController::rows(collect([$places->fresh()]))[0]['handwritten']);

        $report = ShowsController::latestFrom(7);
        $this->assertSame($places->id, $report['id']);
        $this->assertSame('place-7', $report['segment']);
        $this->assertNull(ShowsController::latestFrom(70));   // place-7 must not match place-70, nor the other way round

        $page = $this->get('/shows?show=tour')->assertOk()->viewData('page');
        $this->assertSame("/shows/{$places->id}/watch?then={$longWay->id}", $page['props']['tours'][0]['watch']);
    }

    private function seedShows(): array
    {
        $line = fn (string $speaker, string $name, string $text, array $visuals = [], array $more = []) => $more + ['speaker' => $speaker, 'name' => $name, 'role' => 'Anchor',
            'text' => $text, 'audio' => null, 'seconds' => 3, 'visuals' => $visuals];
        $make = fn (array $a) => Broadcast::create($a + ['date' => now()->toDateString(), 'status' => 'ready', 'seconds' => 60, 'edition' => 'evening']);
        $news = $make(['show' => 'news', 'model' => 'claude-opus-5-5', 'segments' => [
            ['key' => 'open', 'title' => 'The evening edition', 'visual' => ['type' => 'opening'], 'lines' => [
                $line('anchor', 'Avery Eyrie', 'Good evening.'),
                $line('anchor', 'Avery Eyrie', 'The headlines.', [['type' => 'headline', 'title' => 'Iran denies the strike']], ['story_id' => 5, 'chyron' => 'Iran']),
                $line('anchor', 'Avery Eyrie', 'Markets slide.', [['type' => 'headline', 'title' => 'Markets slide']])]],
            ['key' => 'markets', 'title' => 'Markets', 'visual' => ['type' => 'markets', 'quotes' => []], 'lines' => [$line('business', 'Penny', 'Bitcoin fell.')]],
            ['key' => 'close', 'title' => 'Until next time', 'visual' => ['type' => 'close'], 'lines' => [$line('anchor', 'Avery Eyrie', 'Good night.')]]]]);
        $places = $make(['show' => 'places', 'parent_id' => $news->id, 'model' => 'claude (standing in for Gwen)', 'segments' => [
            ['key' => 'places', 'title' => 'Your places', 'visual' => ['type' => 'brand'], 'lines' => [$line('anchor', 'Avery Eyrie', 'Now, your places.')]],
            ['key' => 'place-7', 'title' => 'Riverton', 'place' => true, 'visual' => ['type' => 'weather'], 'lines' => [$line('host:riverton', 'Host', 'Riverton: thirty and clear.')]]]]);
        $longWay = $make(['show' => 'long-way', 'parent_id' => $places->id, 'segments' => [
            ['key' => 'leg-mountains', 'title' => 'The Mountains', 'visual' => ['type' => 'leg', 'title' => 'The Mountains'], 'lines' => [
                $line('wanda', 'Wanda Lust', 'Chamonix: eleven centimetres overnight.', [['type' => 'route', 'leg' => 'The Mountains', 'at' => 0,
                    'places' => [['name' => 'Chamonix', 'lat' => 45.9, 'lon' => 6.9, 'done' => false]]]])]]]]);
        $hourly = $make(['show' => 'hourly', 'edition' => '10h', 'seconds' => 30, 'segments' => [
            ['key' => 'hour', 'title' => 'On the Hour', 'visual' => ['type' => 'hour'], 'lines' => [
                $line('robin', 'Robin Earley', "Ten o'clock. One thing changed.", [['type' => 'hour', 'hour' => 10, 'count' => 1]]),
                $line('robin', 'Robin Earley', 'Iran denies the strike.', [['type' => 'hour-item', 'n' => 1, 'of' => 1, 'kind' => 'story', 'title' => 'Iran denies the strike.']], ['story_id' => 5])]]]]);
        $make(['show' => 'news', 'status' => 'failed', 'segments' => null, 'error' => 'the analyst was busy']);

        return [$news, $places, $longWay, $hourly];
    }
}
