<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    /** The recorder's list of shows answers, with the registry's series (an empty list of items on a new database). */
    public function test_shows_json_lists_the_registry()
    {
        $this->get('/shows.json')->assertOk()
            ->assertJsonFragment(['key' => 'hourly', 'series' => 'Test Newsroom On the Hour', 'keep' => 72])
            ->assertJsonFragment(['key' => 'tour', 'series' => 'Test Newsroom Places'])
            ->assertJsonFragment(['name' => 'Test Newsroom', 'news_series' => 'Test Newsroom News'])
            ->assertJsonPath('items', []);
    }
}
