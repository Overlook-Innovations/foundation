<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Overlook\Foundation\Site\SiteContent;

beforeEach(fn () => config([
    'foundation.site.key' => '9.site',
    'foundation.site.url' => 'https://studio.example',
    'foundation.site.maps_key' => 'maps-key',
]));

/** A fresh read of the site's content, as the next request would make once the five minutes are up. */
function freshContent(): SiteContent
{
    Cache::forget('site-settings');
    app()->forgetInstance(SiteContent::class);

    return app(SiteContent::class);
}

it('lays the platform\'s settings over the content file, and the map follows them', function () {
    Http::fake(['studio.example/settings/v1/current*' => Http::response(['settings' => ['area' => ['mapQuery' => 'Batesville, AR', 'mapZoom' => 40, 'title' => 'Nearby']]])]);
    $content = freshContent();

    expect($content->get('area.title'))->toBe('Nearby')
        ->and($content->get('business.name'))->toBe((new SiteContent(SiteContent::path()))->get('business.name'))
        ->and($content->mapPlace())->toBe('Batesville, AR')
        ->and($content->mapEmbedUrl())->toContain('q=Batesville%2C+AR')->toContain('zoom=21');

    Http::assertSent(fn ($request) => str_contains($request->url(), 'k=9.site'));
});

it('keeps the last good settings when the platform fails or answers badly, and reads the file alone without a platform', function () {
    Http::fakeSequence('studio.example/*')
        ->push(['settings' => ['area' => ['mapQuery' => 'Cave City, AR']]])
        ->push('down', 500)
        ->push(['settings' => ['area' => ['places' => [1, 2]]]]);

    expect(freshContent()->mapPlace())->toBe('Cave City, AR')
        ->and(freshContent()->mapPlace())->toBe('Cave City, AR')
        ->and(freshContent()->mapPlace())->toBe('Cave City, AR');

    Cache::flush();
    config(['foundation.site.key' => null]);
    expect(freshContent()->mapPlace())->toBe((new SiteContent(SiteContent::path()))->mapPlace());
});
