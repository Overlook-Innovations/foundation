<?php

namespace Overlook\Foundation\Site;

use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The settings the studio keeps for this site on the platform instead of in
 * its repository, laid out like content/site.json and laid over it by
 * SiteContent: where the map points, a section switched off, a title.
 *
 * Asked from this server and held for five minutes, as the posts are. A
 * failed or malformed answer keeps the last good settings for a day, and
 * with none the site carries on from its file alone. A site the platform does
 * not host has no key, and no settings. Never read from an artisan command,
 * which needs none and should not wait on the platform.
 */
class SiteSettings
{
    private const string CURRENT = 'site-settings';

    private const string LAST_GOOD = 'site-settings:last-good';

    private const int MAX_DEPTH = 6;

    /** @return array<string, mixed> */
    public function current(): array
    {
        $platform = Platform::site();

        if ($platform === null || (app()->runningInConsole() && ! app()->runningUnitTests())) {
            return [];
        }

        $held = Cache::remember(self::CURRENT, now()->addMinutes(5), function () use ($platform): array {
            $answer = $this->fetch($platform['key'], $platform['url']);

            if ($answer === null) {
                $last = Cache::get(self::LAST_GOOD);

                return ['settings' => is_array($last) ? $last : []];
            }

            Cache::put(self::LAST_GOOD, $answer, now()->addDay());

            return ['settings' => $answer];
        });

        return is_array($held['settings'] ?? null) ? $held['settings'] : [];
    }

    /**
     * The platform's settings, or null when it gave no answer worth keeping.
     *
     * @return array<string, mixed>|null
     */
    private function fetch(string $key, string $url): ?array
    {
        try {
            $answer = Platform::request(2)->acceptJson()->get($url.'/settings/v1/current', ['k' => $key]);
        } catch (Throwable) {
            return null;
        }

        $settings = $answer->successful() ? ($answer->json()['settings'] ?? null) : null;

        return is_array($settings) && $this->wellFormed($settings) ? $settings : null;
    }

    /** Keyed objects of text, numbers and true/false only, a few levels deep. @param array<mixed> $settings */
    private function wellFormed(array $settings, int $depth = 0): bool
    {
        if ($depth > self::MAX_DEPTH || ($settings !== [] && array_is_list($settings))) {
            return false;
        }

        foreach ($settings as $key => $value) {
            $fine = is_string($key) && (is_scalar($value) || (is_array($value) && $this->wellFormed($value, $depth + 1)));

            if (! $fine) {
                return false;
            }
        }

        return true;
    }
}
