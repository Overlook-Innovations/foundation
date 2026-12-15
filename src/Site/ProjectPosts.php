<?php

namespace Overlook\Foundation\Site;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Posts about finished jobs, as the platform publishes them. Each is written
 * there from what the business sent about one job, so a post appears on the
 * site without a deploy.
 *
 * Asked from this server, never the visitor's browser, and held for five
 * minutes, so a slow or missing platform costs one request in five minutes
 * and never a broken page: a failed or malformed answer serves the last good
 * list for up to a day, and none after that. A site the platform does not
 * host has no key, and no posts.
 *
 * @phpstan-type Photo array{src: string, alt: string, video: bool}
 * @phpstan-type Video array{src: string, poster: string}
 * @phpstan-type Post array{slug: string, title: string, description: string, service: string, town: string, service_page: string|null, completed: string|null, published_at: string, body: list<string>, images: list<Photo>, videos: list<Video>}
 * @phpstan-type Card array{slug: string, title: string, service: string, town: string, service_page: string|null, completed: string|null, image: Photo|null}
 */
class ProjectPosts
{
    private const string LIST = 'project-posts';

    private const string LAST_GOOD = 'project-posts:last-good';

    public function __construct(private readonly SiteContent $site) {}

    /**
     * Every published post, newest first.
     *
     * @return list<Post>
     */
    public function all(): array
    {
        $platform = Platform::site();

        if ($platform === null) {
            return [];
        }

        return Cache::remember(self::LIST, now()->addMinutes(5), function () use ($platform): array {
            $posts = $this->fetch($platform['key'], $platform['url']);

            if ($posts === null) {
                $held = Cache::get(self::LAST_GOOD);

                return is_array($held) ? array_values($held) : [];
            }

            Cache::put(self::LAST_GOOD, $posts, now()->addDay());

            return $posts;
        });
    }

    /**
     * @return Post|null
     */
    public function find(string $slug): ?array
    {
        foreach ($this->all() as $post) {
            if ($post['slug'] === $slug) {
                return $post;
            }
        }

        return null;
    }

    /**
     * What a list of posts shows of each: enough to name and link it, with
     * its first photo, and none of its words.
     *
     * @return list<Card>
     */
    public function cards(): array
    {
        return array_map(fn (array $post): array => [
            'slug' => $post['slug'],
            'title' => $post['title'],
            'service' => $post['service'],
            'town' => $post['town'],
            'service_page' => $post['service_page'],
            'completed' => $post['completed'],
            'image' => $post['images'][0] ?? null,
        ], $this->all());
    }

    /**
     * The cards for the jobs finished in one town, newest first.
     *
     * @return list<Card>
     */
    public function cardsInTown(string $town): array
    {
        $wanted = SiteContent::townKey($town);

        return array_values(array_filter($this->cards(), fn (array $card): bool => SiteContent::townKey($card['town']) === $wanted));
    }

    /**
     * The platform's answer, or null when it gave none worth keeping. An empty
     * list is an answer: the business has no posts.
     *
     * @return list<Post>|null
     */
    private function fetch(string $key, string $url): ?array
    {
        try {
            $answer = Platform::request()->acceptJson()->get($url.'/posts/v1/list', ['k' => $key]);
            $posts = $answer->successful() ? $answer->json('posts') : null;
        } catch (Throwable) {
            return null;
        }

        if (! is_array($posts) || ! array_is_list($posts)) {
            return null;
        }

        $kept = [];

        foreach ($posts as $post) {
            $post = $this->post($post);

            if ($post !== null && ! isset($kept[$post['slug']])) {
                $kept[$post['slug']] = $post;
            }
        }

        $kept = array_values($kept);
        usort($kept, fn (array $a, array $b): int => strcmp($b['published_at'], $a['published_at']));

        return $kept;
    }

    /**
     * One post as the pages draw it, or null when it is not one: a post that
     * is missing a part is left out rather than drawn with a hole in it.
     *
     * @return Post|null
     */
    private function post(mixed $post): ?array
    {
        if (! is_array($post)) {
            return null;
        }

        $slug = $post['slug'] ?? null;
        $description = $post['description'] ?? null;
        $body = $post['body'] ?? null;
        $images = $post['images'] ?? null;
        $published = $this->date($post['published_at'] ?? null);

        if (! is_string($slug) || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $slug) !== 1
            || ! is_string($description)
            || ! is_array($body) || $body === [] || ! array_is_list($body)
            || ! is_array($images) || ! array_is_list($images)
            || $published === null) {
            return null;
        }

        $words = [];

        foreach (['title', 'service', 'town'] as $field) {
            $value = $post[$field] ?? null;

            if (! is_string($value) || trim($value) === '') {
                return null;
            }

            $words[$field] = $value;
        }

        $paragraphs = [];

        foreach ($body as $paragraph) {
            if (! is_string($paragraph) || trim($paragraph) === '') {
                return null;
            }

            $paragraphs[] = $paragraph;
        }

        $photos = [];

        foreach ($images as $image) {
            $src = is_array($image) ? ($image['src'] ?? null) : null;
            $alt = is_array($image) ? ($image['alt'] ?? null) : null;

            if (! is_string($src) || preg_match('#^https?://[^\s"<>]+$#', $src) !== 1 || ! is_string($alt)) {
                return null;
            }

            /** A still standing in for a video, on a post sent with videos alone: a page that shows the videos can skip it. */
            $photos[] = ['src' => $src, 'alt' => $alt, 'video' => is_array($image) && ($image['video'] ?? false) === true];
        }

        /** Videos came later than the rest of a post, so one the platform does not send, or sends wrong, is left out alone. */
        $videos = [];

        foreach (is_array($post['videos'] ?? null) ? $post['videos'] : [] as $video) {
            $src = is_array($video) ? ($video['src'] ?? null) : null;
            $poster = is_array($video) ? ($video['poster'] ?? null) : null;

            if (is_string($src) && is_string($poster) && preg_match('#^https?://[^\s"<>]+$#', $src) === 1 && preg_match('#^https?://[^\s"<>]+$#', $poster) === 1) {
                $videos[] = ['src' => $src, 'poster' => $poster];
            }
        }

        $page = $post['service_page'] ?? null;
        $completed = $post['completed'] ?? null;

        return [
            'slug' => $slug,
            'title' => $words['title'],
            'description' => $description,
            'service' => $words['service'],
            'town' => $words['town'],
            /** A person chose it on the platform, which cannot see this site's pages: one this site does not have links nowhere. */
            'service_page' => is_string($page) && $this->site->servicePage($page) !== null ? $page : null,
            'completed' => is_string($completed) && trim($completed) !== '' ? $completed : null,
            'published_at' => $published,
            'body' => $paragraphs,
            'images' => $photos,
            'videos' => $videos,
        ];
    }

    /** A machine date in one zone, so the newest sorts first whatever zone each was written in. */
    private function date(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $value) !== 1) {
            return null;
        }

        try {
            return (new DateTimeImmutable($value))->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM);
        } catch (Throwable) {
            return null;
        }
    }
}
