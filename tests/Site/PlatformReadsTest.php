<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Overlook\Foundation\Foundation;
use Overlook\Foundation\Site\GoogleRating;
use Overlook\Foundation\Site\LiveMenu;
use Overlook\Foundation\Site\ProjectPosts;

beforeEach(fn () => config(['foundation.site.key' => '9.site', 'foundation.site.url' => 'https://studio.example']));

function post(array $overrides = []): array
{
    return [
        'slug' => 'seamless-run-on-elm',
        'title' => 'A seamless run on Elm Street',
        'description' => 'Forty feet of seamless gutter.',
        'service' => 'Seamless gutters',
        'town' => 'Pine Ford',
        'service_page' => 'seamless-gutters',
        'completed' => 'November 2026',
        'published_at' => '2026-11-20T15:00:00-06:00',
        'body' => ['The old gutters pulled away from the fascia.'],
        'images' => [['src' => 'https://studio.example/post-photos/1/a.jpg', 'alt' => 'New gutter on a brick house']],
        ...$overrides,
    ];
}

it('reads the rating from the platform, naming its own version', function () {
    Http::fake(['studio.example/reviews/v1/rating*' => Http::response(['rating' => 4.9, 'count' => 41, 'url' => 'https://maps.example/cedar', 'as_of' => '2026-12-01'])]);

    expect(app(GoogleRating::class)->current())->toBe(['rating' => 4.9, 'count' => 41, 'url' => 'https://maps.example/cedar', 'as_of' => '2026-12-01']);

    Http::assertSent(fn ($request) => $request->header(Foundation::VERSION_HEADER) === [Foundation::version()]);
});

it('shows the typed rating on a site the platform does not host', function () {
    config(['foundation.site.key' => null]);
    Http::fake();

    expect(app(GoogleRating::class)->current())->toMatchArray(['rating' => 4.8, 'count' => 37]);
    Http::assertNothingSent();
});

it('keeps well-formed posts, newest first, and drops the rest', function () {
    Http::fake(['studio.example/posts/v1/list*' => Http::response(['posts' => [
        post(['slug' => 'older', 'published_at' => '2026-10-01T12:00:00Z', 'service_page' => 'roofing']),
        post(),
        post(['slug' => 'no-photo-address', 'images' => [['src' => 'javascript:alert(1)', 'alt' => '']]]),
        post(['slug' => 'empty-body', 'body' => []]),
        post(['slug' => 'filmed', 'published_at' => '2026-09-01T12:00:00Z', 'images' => [['src' => 'https://studio.example/post-photos/2/v0.webp', 'alt' => '', 'video' => true]], 'videos' => [
            ['src' => 'https://studio.example/post-videos/2/0', 'poster' => 'https://studio.example/post-photos/2/v0.webp'],
            ['src' => 'javascript:alert(1)', 'poster' => 'https://studio.example/post-photos/2/v1.webp'],
        ]]),
    ]])]);

    $posts = app(ProjectPosts::class)->all();

    expect(array_column($posts, 'slug'))->toBe(['seamless-run-on-elm', 'older', 'filmed'])
        ->and($posts[0]['videos'])->toBe([])
        ->and($posts[2]['images'][0]['video'])->toBeTrue()
        ->and($posts[2]['videos'])->toBe([['src' => 'https://studio.example/post-videos/2/0', 'poster' => 'https://studio.example/post-photos/2/v0.webp']])
        ->and($posts[0]['published_at'])->toBe('2026-11-20T21:00:00+00:00')
        ->and($posts[1]['service_page'])->toBeNull();
});

it('serves the last good list when the platform fails', function () {
    Http::fakeSequence('studio.example/*')
        ->push(['posts' => [post()]])
        ->pushStatus(500);

    expect(app(ProjectPosts::class)->all())->toHaveCount(1);

    Cache::forget('project-posts');

    expect(app(ProjectPosts::class)->all())->toHaveCount(1);
});

it('keeps the well-formed part of the live menu, and serves the last good one when the platform fails', function () {
    Http::fakeSequence('studio.example/menus/v1/current*')
        ->push(['menu' => ['as_of' => '2026-12-12T15:00:00+00:00', 'categories' => [
            ['name' => 'Sandwiches', 'items' => [
                ['name' => 'The Lakeside', 'price_cents' => 1185, 'unit' => null, 'available' => true],
                ['name' => 'Soup of the day', 'price_cents' => null, 'unit' => null, 'available' => true],
                ['name' => 'Free money', 'price_cents' => -100, 'unit' => null, 'available' => true],
                ['name' => '', 'price_cents' => 100],
            ]],
            ['name' => 'Empty', 'items' => [['name' => ['not text']]]],
        ]]])
        ->pushStatus(500)
        ->push(['menu' => null]);

    $menu = ['as_of' => '2026-12-12T15:00:00+00:00', 'categories' => [['name' => 'Sandwiches', 'items' => [
        ['name' => 'The Lakeside', 'price_cents' => 1185, 'unit' => null, 'available' => true],
        ['name' => 'Soup of the day', 'price_cents' => null, 'unit' => null, 'available' => true],
    ]]]];

    expect(app(LiveMenu::class)->current())->toEqual($menu);

    Cache::forget('live-menu');
    expect(app(LiveMenu::class)->current())->toEqual($menu);

    Cache::forget('live-menu');
    expect(app(LiveMenu::class)->current())->toBeNull();

    Http::assertSent(fn ($request) => $request->header(Foundation::VERSION_HEADER) === [Foundation::version()]);
});
