<?php

namespace Overlook\Foundation\Site;

use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The business's Google rating, as the platform last read it.
 *
 * Asked from this server, never the visitor's browser, and held for an hour,
 * so a slow or missing platform costs one request an hour and never a broken
 * page. A site the platform does not host has no key, and shows the figures
 * typed into the content file instead, if any.
 */
class GoogleRating
{
    public function __construct(private readonly SiteContent $site) {}

    /**
     * @return array{rating: float, count: int, url: string, as_of: string}|null
     */
    public function current(): ?array
    {
        $platform = Platform::site();

        if ($platform === null) {
            return $this->typed();
        }

        return Cache::remember('google-rating', now()->addHour(), function () use ($platform): ?array {
            try {
                $answer = Platform::request()->acceptJson()->get($platform['url'].'/reviews/v1/rating', ['k' => $platform['key']]);
            } catch (Throwable) {
                return null;
            }

            $rating = $answer->successful() ? $answer->json() : null;

            return is_array($rating) && is_numeric($rating['rating'] ?? null) && is_string($rating['url'] ?? null)
                ? ['rating' => (float) $rating['rating'], 'count' => (int) ($rating['count'] ?? 0), 'url' => $rating['url'], 'as_of' => (string) ($rating['as_of'] ?? '')]
                : null;
        });
    }

    /**
     * @return array{rating: float, count: int, url: string, as_of: string}|null
     */
    private function typed(): ?array
    {
        $google = $this->site->get('reviews.google');

        return is_array($google) && is_numeric($google['rating'] ?? null) && is_string($google['url'] ?? null)
            ? ['rating' => (float) $google['rating'], 'count' => (int) ($google['count'] ?? 0), 'url' => $google['url'], 'as_of' => (string) ($google['asOf'] ?? '')]
            : null;
    }
}
