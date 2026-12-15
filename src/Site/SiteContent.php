<?php

namespace Overlook\Foundation\Site;

use Illuminate\Support\Str;
use RuntimeException;

/**
 * The site's facts, read from content/site.json, with the settings the studio
 * keeps for it on the platform laid over the file (SiteSettings).
 *
 * The same file the site's pages import, so the structured data a crawler
 * reads, the link-preview tags and the services the estimate form accepts can
 * never drift from what the page says. Nothing in PHP restates a fact about
 * the business.
 */
class SiteContent
{
    /** @var array<string, mixed>|null */
    private ?array $content = null;

    public function __construct(private readonly ?string $path = null) {}

    /** Where the content file is expected, whether or not it is there. */
    public static function path(): string
    {
        $configured = config('foundation.site.content');

        return is_string($configured) && $configured !== '' ? $configured : base_path('content/site.json');
    }

    /**
     * Whether this application is a marketing site at all. Everything under
     * Site\ stays out of the way of an application without a content file.
     */
    public static function present(): bool
    {
        return is_file(self::path());
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        if ($this->content !== null) {
            return $this->content;
        }

        $path = $this->path ?? self::path();
        $decoded = json_decode((string) @file_get_contents($path), true);

        if (! is_array($decoded)) {
            throw new RuntimeException("The site's content file is missing or is not valid JSON ({$path}).");
        }

        /** Only the site's own file takes the platform's settings; a file named outright is read as it is. */
        $settings = $this->path === null ? app(SiteSettings::class)->current() : [];

        return $this->content = $settings === [] ? $decoded : array_replace_recursive($decoded, $settings);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return data_get($this->all(), $key, $default);
    }

    /** "City, ST", or as much of it as the content file gives. */
    public function place(): string
    {
        return trim($this->get('business.city', '').', '.$this->get('business.state', ''), ', ');
    }

    /**
     * The map the estimate page shows, or null for none.
     *
     * An embed URL written into the content file wins, so a map pasted from
     * Google's "Embed a map" still works without a key. Otherwise the studio's
     * key draws the business's town — not its street address, which a trade
     * working from home should not have pinned for them — unless the content
     * file names another place in `area.mapQuery` or turns the map off. The
     * zoom is `area.mapZoom`, 1 (the world) to 21 (a building), 10 by default.
     */
    public function mapEmbedUrl(?string $place = null, ?int $zoom = null): ?string
    {
        if ($this->get('area.map') === false) {
            return null;
        }

        $pasted = $this->get('area.mapEmbed');

        /** A pasted map shows the business, so it stands in only for the business's own map, never another town's. */
        if ($place === null && is_string($pasted) && $pasted !== '') {
            return $pasted;
        }

        $key = config('foundation.site.maps_key');
        $place ??= $this->mapPlace();
        $zoom ??= is_numeric($this->get('area.mapZoom')) ? (int) $this->get('area.mapZoom') : 10;

        if (! is_string($key) || $key === '' || $place === null) {
            return null;
        }

        return 'https://www.google.com/maps/embed/v1/place?'.http_build_query([
            'key' => $key,
            'q' => $place,
            'zoom' => max(1, min(21, $zoom)),
        ]);
    }

    /** Where the map is centred and directions lead: `area.mapQuery`, else the business's town. */
    public function mapPlace(): ?string
    {
        $place = $this->get('area.mapQuery') ?: $this->place();

        return is_string($place) && $place !== '' ? $place : null;
    }

    /**
     * One page of the site beyond home, contact and privacy, by its address.
     * A business that had a page per service keeps each one where it was.
     *
     * @return array<string, mixed>|null
     */
    public function servicePage(string $slug): ?array
    {
        foreach ((array) $this->get('servicePages', []) as $page) {
            if (is_array($page) && ($page['slug'] ?? null) === $slug) {
                return $page;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public function servicePageSlugs(): array
    {
        return array_values(array_filter(array_map(
            fn (mixed $page): ?string => is_array($page) && is_string($page['slug'] ?? null) ? $page['slug'] : null,
            (array) $this->get('servicePages', []),
        )));
    }

    /**
     * A page for each town in the service area other than the business's own,
     * for a design that draws them (`area.townPages: true`). The address names
     * the state too, as a search for the town does.
     *
     * @return list<array{slug: string, name: string, place: string, note: string|null}>
     */
    public function townPages(): array
    {
        if ($this->get('area.townPages') !== true) {
            return [];
        }

        $home = self::townKey((string) $this->get('business.city', ''));
        $state = (string) $this->get('business.state', '');
        $pages = [];

        foreach ((array) $this->get('area.places', []) as $place) {
            $name = is_array($place) ? ($place['name'] ?? null) : null;

            if (! is_string($name) || trim($name) === '' || self::townKey($name) === $home) {
                continue;
            }

            $name = trim($name);
            $slug = Str::slug(trim("{$name} {$state}"));
            $pages[$slug] ??= [
                'slug' => $slug,
                'name' => $name,
                'place' => trim("{$name}, {$state}", ', '),
                'note' => is_string($place['note'] ?? null) && $place['note'] !== '' ? $place['note'] : null,
            ];
        }

        return array_values($pages);
    }

    /**
     * @return array{slug: string, name: string, place: string, note: string|null}|null
     */
    public function townPage(string $slug): ?array
    {
        foreach ($this->townPages() as $page) {
            if ($page['slug'] === $slug) {
                return $page;
            }
        }

        return null;
    }

    /**
     * A town as two people would both mean it: "Southside", "southside, AR"
     * and " Southside " are one place. A job's town is typed by hand.
     */
    public static function townKey(string $town): string
    {
        return Str::lower(Str::squish(Str::before($town, ',')));
    }

    /**
     * Where an address from the business's old site lives now, or null when
     * it was never one. Old sites disagree about case and trailing slashes,
     * so neither counts.
     */
    public function redirectFor(string $path): ?string
    {
        $wanted = strtolower(trim($path, '/'));

        foreach ((array) $this->get('redirects', []) as $from => $to) {
            if (is_string($to) && $to !== '' && strtolower(trim((string) $from, '/')) === $wanted) {
                return $to;
            }
        }

        return null;
    }

    /**
     * The services the estimate form offers, as their titles, with the
     * catch-all last so a visitor whose job is not listed can still ask.
     *
     * @return list<string>
     */
    public function serviceOptions(): array
    {
        $titles = array_map(
            fn (array $service): string => (string) $service['title'],
            (array) $this->get('services.items', []),
        );

        $other = $this->get('services.other');

        return array_values(array_filter([...$titles, is_string($other) ? $other : null]));
    }

    /**
     * The colour a phone draws its browser chrome in, or null when the content
     * file gives none. Only a hex colour passes, because it is written into
     * the page head.
     */
    public function themeColor(): ?string
    {
        $color = $this->get('seo.themeColor');

        return is_string($color) && preg_match('/^#[0-9a-fA-F]{3,8}$/', $color) === 1 ? $color : null;
    }
}
