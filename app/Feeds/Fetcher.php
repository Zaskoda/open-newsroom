<?php

namespace App\Feeds;

use App\Models\Event;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use SimpleXMLElement;

/**
 * Base class for every data source.
 *
 * A fetcher downloads one feed, turns it into rows (events / headlines /
 * metrics / snapshots) and returns how many *new* items it found.
 * The `feeds:poll` command decides when each fetcher runs and records
 * success or failure in the `sources` table.
 */
abstract class Fetcher
{
    public function __construct(public string $key, public array $config) {}

    /** Download + store. Return the number of new items. */
    abstract public function fetch(): int;

    protected function http(): PendingRequest
    {
        // a source can ask for a browser's user agent ('user_agent' => 'browser'): some sites refuse feed readers
        $ua = ($this->config['user_agent'] ?? null) === 'browser' ? config('engine.browser_user_agent') : config('engine.user_agent');

        return Http::withUserAgent($ua)
            ->timeout(30)
            ->connectTimeout(10)
            ->withOptions(['force_ip_resolve' => 'v4'])   // this network's IPv6 has been unreliable
            ->retry(2, 3000, throw: false);
    }

    protected function get(?string $url = null, array $query = []): Response
    {
        // Only pass $query when non-empty: an empty array would replace a query string already in the URL.
        return $this->http()->get($url ?? $this->config['url'], $query ?: null)->throw();
    }

    protected function xml(string $body): SimpleXMLElement
    {
        $prev = libxml_use_internal_errors(true);
        // LIBXML_NONET: never let a feed make us fetch external entities
        $xml = simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_use_internal_errors($prev);
        if ($xml === false) {
            throw new RuntimeException('could not parse XML from '.$this->key);
        }

        return $xml;
    }

    /** Insert or update an event; returns true if it is new. */
    protected function upsertEvent(string $externalId, array $fields): bool
    {
        $event = Event::updateOrCreate(
            ['source_key' => $this->key, 'external_id' => $externalId],
            $fields,
        );

        return $event->wasRecentlyCreated;
    }
}
