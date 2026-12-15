<?php

namespace Overlook\Foundation\Site\Seo;

use Closure;
use Illuminate\Http\Request;
use Overlook\Foundation\Site\ProjectPosts;
use Overlook\Foundation\Site\SiteContent;

/**
 * The one list of public pages. The page head, the shared title, the sitemap
 * and the tests all read it, so a page's title is written once.
 *
 * Home, contact, privacy, the content file's service pages and towns, and the
 * platform's posts are known here. A page a design adds (an about page, a gallery) is
 * named once with {@see self::add()} from the site's service provider, and is
 * then in the sitemap, llms.txt and its own page head like the rest.
 *
 * A page whose meta depends on a record (a service, a project post) hands its
 * own to {@see self::use()} from the controller instead of a registry entry.
 */
class SitePages
{
    /** @var array<string, array{path: string, meta: Closure(SiteContent): PageMeta}> */
    private array $added = [];

    public function __construct(private readonly SiteContent $site, private readonly ProjectPosts $posts) {}

    /**
     * A page this site's design adds, by its route name and address.
     *
     * @param  Closure(SiteContent): PageMeta  $meta
     */
    public function add(string $routeName, string $path, Closure $meta): static
    {
        $this->added[$routeName] = ['path' => '/'.ltrim($path, '/'), 'meta' => $meta];

        return $this;
    }

    /**
     * The paths the sitemap and llms.txt list, home first. Posts about
     * finished jobs are read as the platform has them now, so one published
     * since the last deploy is listed.
     *
     * @return list<string>
     */
    public function sitemap(): array
    {
        $posts = array_map(fn (array $post): string => '/projects/'.$post['slug'], $this->posts->all());

        return array_values(array_unique([
            '/',
            ...array_map(fn (string $slug): string => '/'.$slug, $this->site->servicePageSlugs()),
            ...array_values(array_map(
                fn (array $town): string => '/areas/'.$town['slug'],
                array_filter($this->site->townPages(), fn (array $town): bool => $this->forTown($town['slug'])?->indexable === true),
            )),
            ...array_values(array_map(
                fn (array $page): string => $page['path'],
                array_filter($this->added, fn (array $page, string $name): bool => $this->for($name)?->indexable === true, ARRAY_FILTER_USE_BOTH),
            )),
            ...($posts === [] ? [] : ['/projects', ...$posts]),
            '/contact',
            '/privacy',
        ]));
    }

    /** The meta a service page hands over, so its controller and llms.txt describe it alike. */
    public function forService(string $slug): ?PageMeta
    {
        $page = $this->site->servicePage($slug);

        return $page === null ? null : new PageMeta(
            title: (string) ($page['title'] ?? ''),
            description: (string) ($page['description'] ?? ''),
            trail: [['name' => (string) ($page['service'] ?? $page['title'] ?? $slug), 'path' => '/'.$slug]],
        );
    }

    /**
     * The meta a town's page hands over. It may be indexed only once a job
     * finished there is published: before that the page differs from every
     * other town's by its name alone, which search engines read as a doorway
     * and hold against the whole site.
     */
    public function forTown(string $slug): ?PageMeta
    {
        $town = $this->site->townPage($slug);

        if ($town === null) {
            return null;
        }

        $business = (string) $this->site->get('business.name');
        $jobs = $this->posts->cardsInTown($town['name']);
        $services = array_slice($this->site->serviceOptions(), 0, 3);
        $template = $this->site->get('area.townTitle');
        $home = $this->site->get('business.city');

        return new PageMeta(
            title: is_string($template) && $template !== '' ? str_replace('{town}', $town['place'], $template) : "{$business} in {$town['place']}",
            description: implode(' ', array_filter([
                is_string($home) && $home !== '' ? "{$business}, based in {$home}, works in {$town['place']}." : "{$business} works in {$town['place']}.",
                $services === [] ? null : implode(', ', $services).'.',
                $jobs === [] ? null : 'See jobs finished there and ask for an estimate.',
            ])),
            trail: [['name' => $town['place'], 'path' => '/areas/'.$slug]],
            indexable: $jobs !== [],
        );
    }

    /**
     * The meta a post about a finished job hands over, with its first photo
     * as its link preview.
     *
     * @param  array{slug: string, title: string, description: string, images: list<array{src: string, alt: string}>}  $post
     */
    public function forPost(array $post): PageMeta
    {
        return new PageMeta(
            title: $post['title'],
            description: $post['description'],
            trail: [
                ['name' => 'Projects', 'path' => '/projects'],
                ['name' => $post['title'], 'path' => '/projects/'.$post['slug']],
            ],
            image: $post['images'][0]['src'] ?? null,
        );
    }

    /**
     * The meta for the list of posts about finished jobs, which exists only
     * while there is one. Worded as every inner page of a layout is, so the
     * address says the same thing whichever layout draws it.
     */
    public function forProjects(): PageMeta
    {
        $business = (string) $this->site->get('business.name');
        $place = trim($this->site->get('business.city', '').', '.$this->site->get('business.state', ''), ', ');
        $descriptor = (string) $this->site->get('business.descriptor', '');

        return new PageMeta(
            title: $this->override('projects', 'title') ?? ($descriptor !== '' ? "Projects — {$descriptor}" : ($place === '' ? 'Projects' : "Projects in {$place}")),
            description: $this->override('projects', 'description') ?? ($place === '' ? "Projects: {$business}." : "Projects: {$business}, {$place}."),
            trail: [['name' => 'Projects', 'path' => '/projects']],
        );
    }

    public function for(?string $routeName): ?PageMeta
    {
        $business = (string) $this->site->get('business.name');
        $place = trim($this->site->get('business.city', '').', '.$this->site->get('business.state', ''), ', ');
        $cta = (string) $this->site->get('contact.cta', 'Contact');

        return match ($routeName) {
            'home' => new PageMeta(
                title: (string) $this->site->get('seo.title'),
                description: (string) $this->site->get('seo.description'),
            ),
            'contact' => new PageMeta(
                title: $this->override('contact', 'title') ?? ($place === '' ? $cta : "{$cta} in {$place}"),
                description: $this->override('contact', 'description') ?? ($place === '' ? "{$cta}: {$business}." : "{$cta}: {$business} in {$place}."),
                trail: [['name' => $cta, 'path' => '/contact']],
                type: 'ContactPage',
            ),
            'privacy' => new PageMeta(
                title: $this->override('privacy', 'title') ?? 'Privacy',
                description: $this->override('privacy', 'description') ?? "How {$business} handles the information you share through this website.",
                trail: [['name' => 'Privacy', 'path' => '/privacy']],
            ),
            default => isset($this->added[(string) $routeName]) ? ($this->added[(string) $routeName]['meta'])($this->site) : null,
        };
    }

    /** Whatever page the sitemap lists at this address, described as its own head describes it. */
    public function forPath(string $path): ?PageMeta
    {
        $path = '/'.trim($path, '/');

        foreach (['home' => '/', 'contact' => '/contact', 'privacy' => '/privacy'] as $name => $known) {
            if ($path === $known) {
                return $this->for($name);
            }
        }

        foreach ($this->added as $name => $page) {
            if ($page['path'] === $path) {
                return $this->for($name);
            }
        }

        if ($path === '/projects') {
            return $this->posts->all() === [] ? null : $this->forProjects();
        }

        if (str_starts_with($path, '/areas/')) {
            return $this->forTown(substr($path, strlen('/areas/')));
        }

        if (str_starts_with($path, '/projects/')) {
            $post = $this->posts->find(substr($path, strlen('/projects/')));

            return $post === null ? null : $this->forPost($post);
        }

        return $this->forService(ltrim($path, '/'));
    }

    /** Set the meta for a page the registry cannot know, such as one read from a record. */
    public function use(PageMeta $meta): void
    {
        request()->attributes->set(PageMeta::class, $meta);
    }

    public function current(Request $request): ?PageMeta
    {
        return $request->attributes->get(PageMeta::class) ?? $this->for($request->route()?->getName());
    }

    /**
     * Whether this response may be indexed: only once the client has agreed to
     * go live, and only on the configured domain, never the host's own
     * hostname, which serves the same pages.
     */
    public function indexable(Request $request, ?PageMeta $meta): bool
    {
        return config('foundation.site.indexable')
            && $request->getHost() === parse_url((string) config('app.url'), PHP_URL_HOST)
            && ($meta?->indexable ?? false);
    }

    /** An address on the configured domain, whatever host the request came in on, without its query string. */
    public static function url(string $path = '/'): string
    {
        $path = '/'.ltrim((string) parse_url($path, PHP_URL_PATH), '/');

        return rtrim((string) config('app.url'), '/').($path === '/' ? '/' : $path);
    }

    private function override(string $page, string $field): ?string
    {
        $value = $this->site->get("seo.pages.{$page}.{$field}");

        return is_string($value) && $value !== '' ? $value : null;
    }
}
