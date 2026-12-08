<?php

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Overlook\Foundation\Site\Seo\PageMeta;
use Overlook\Foundation\Site\Seo\SitePages;
use Overlook\Foundation\Site\Seo\StructuredData;
use Overlook\Foundation\Site\SiteContent;

beforeEach(function () {
    Http::fake();
    View::addLocation(__DIR__.'/../fixtures/views');
    Route::middleware('web')->get('/', fn () => view('site-page'))->name('home');
    Route::middleware('web')->get('seamless-gutters', function (SitePages $pages, SiteContent $site, StructuredData $data) {
        $pages->use($pages->forService('seamless-gutters'));

        return view('site-page', ['pageNodes' => $data->faq($site->servicePage('seamless-gutters'), 'seamless-gutters')]);
    });
});

function goLive(): void
{
    config(['foundation.site.indexable' => true]);
}

it('keeps every page out of search before launch', function () {
    $page = $this->get('https://cedarhollow.example/')->getContent();

    expect($page)->toContain('<title>Cedar Hollow Gutters</title>')
        ->and($page)->toContain('<meta name="robots" content="noindex, nofollow">')
        ->and($page)->not->toContain('rel="canonical"');

    expect($this->get('https://cedarhollow.example/robots.txt')->getContent())->toBe("User-agent: *\nDisallow: /\n");
    $this->get('https://cedarhollow.example/llms.txt')->assertNotFound();
});

it('describes a live page from the server, on the configured domain only', function () {
    goLive();

    $page = $this->get('https://cedarhollow.example/seamless-gutters')->getContent();

    expect($page)->toContain('<title>Seamless gutters in Cedar Hollow - Cedar Hollow Gutters</title>')
        ->and($page)->toContain('<link rel="canonical" href="https://cedarhollow.example/seamless-gutters">')
        ->and($page)->toContain('"@type":"FAQPage"')
        ->and($page)->toContain('"@type":"HomeAndConstructionBusiness"')
        ->and($page)->toContain('<meta name="theme-color" content="#1d3b2a">');

    expect($this->get('https://cedarhollow-production.laravel.cloud/seamless-gutters')->getContent())
        ->toContain('<meta name="robots" content="noindex, nofollow">');
});

it('lists the pages a design adds in the sitemap and llms.txt', function () {
    goLive();
    app(SitePages::class)
        ->add('about', '/about', fn (SiteContent $site) => new PageMeta('About us', 'Who runs '.$site->get('business.name').'.'))
        ->add('thanks', '/thanks', fn () => new PageMeta('Thanks', 'Sent.', indexable: false));

    $sitemap = $this->get('https://cedarhollow.example/sitemap.xml')->getContent();

    expect($sitemap)->toContain('<loc>https://cedarhollow.example/about</loc>')
        ->and($sitemap)->toContain('<loc>https://cedarhollow.example/seamless-gutters</loc>')
        ->and($sitemap)->not->toContain('/thanks');

    expect($this->get('https://cedarhollow.example/llms.txt')->getContent())
        ->toContain('- [About us](https://cedarhollow.example/about): Who runs Cedar Hollow Gutters.')
        ->and($this->get('https://cedarhollow.example/robots.txt')->getContent())
        ->toBe("User-agent: *\nDisallow:\nSitemap: https://cedarhollow.example/sitemap.xml\n");
});
