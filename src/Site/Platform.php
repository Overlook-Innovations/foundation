<?php

namespace Overlook\Foundation\Site;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Overlook\Foundation\Foundation;

/**
 * A call from this site's server to the studio's platform. Never the visitor's
 * browser, and always short: every caller treats a slow or missing platform as
 * no answer and carries on.
 */
final class Platform
{
    public static function request(int $timeoutSeconds = 3): PendingRequest
    {
        return Http::timeout($timeoutSeconds)->withHeaders([Foundation::VERSION_HEADER => Foundation::version()]);
    }

    /**
     * The platform's address and this site's key, or null when the platform does not host this site.
     *
     * @return array{key: string, url: string}|null
     */
    public static function site(): ?array
    {
        $key = config('foundation.site.key');
        $url = config('foundation.site.url');

        return is_string($key) && $key !== '' && is_string($url) && $url !== ''
            ? ['key' => $key, 'url' => rtrim($url, '/')]
            : null;
    }
}
