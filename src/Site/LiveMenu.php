<?php

namespace Overlook\Foundation\Site;

use DateTimeImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The menu at the prices the business's register charges, as the platform
 * reads it from their point of sale every hour. Names, prices, categories and
 * whether an item is sold out: never descriptions, which stay on the site.
 *
 * Asked from this server and held for five minutes, as the posts are. A
 * failed or malformed answer serves the last good menu for up to a day; a
 * null menu is an answer (not connected, or too old to stand behind), and the
 * site then shows the menu typed on it. A site the platform does not host has
 * no key, and no live menu.
 *
 * @phpstan-type Item array{name: string, price_cents: int|null, unit: string|null, available: bool}
 * @phpstan-type Category array{name: string|null, items: list<Item>}
 * @phpstan-type Menu array{categories: list<Category>, as_of: string}
 */
class LiveMenu
{
    private const string CURRENT = 'live-menu';

    private const string LAST_GOOD = 'live-menu:last-good';

    private const int MAX_ITEMS = 1500;

    /**
     * @return Menu|null
     */
    public function current(): ?array
    {
        $platform = Platform::site();

        if ($platform === null) {
            return null;
        }

        $held = Cache::remember(self::CURRENT, now()->addMinutes(5), function () use ($platform): array {
            $answer = $this->fetch($platform['key'], $platform['url']);

            if ($answer === false) {
                $last = Cache::get(self::LAST_GOOD);

                return ['menu' => is_array($last) ? $last : null];
            }

            Cache::put(self::LAST_GOOD, $answer, now()->addDay());

            return ['menu' => $answer];
        });

        return $held['menu'] ?? null;
    }

    /**
     * The platform's menu, null when it says there is none, or false when it
     * gave no answer worth keeping.
     *
     * @return Menu|null|false
     */
    private function fetch(string $key, string $url): array|null|false
    {
        try {
            $answer = Platform::request()->acceptJson()->get($url.'/menus/v1/current', ['k' => $key]);
        } catch (Throwable) {
            return false;
        }

        $body = $answer->successful() ? $answer->json() : null;

        if (! is_array($body) || ! array_key_exists('menu', $body)) {
            return false;
        }

        if ($body['menu'] === null) {
            return null;
        }

        return is_array($body['menu']) ? ($this->menu($body['menu']) ?? false) : false;
    }

    /**
     * @param  array<mixed>  $menu
     * @return Menu|null
     */
    private function menu(array $menu): ?array
    {
        $categories = $menu['categories'] ?? null;
        $asOf = $menu['as_of'] ?? null;

        if (! is_array($categories) || ! array_is_list($categories) || ! is_string($asOf) || ! $this->isDate($asOf)) {
            return null;
        }

        $kept = [];
        $count = 0;

        foreach ($categories as $category) {
            $name = is_array($category) ? ($category['name'] ?? null) : null;
            $items = is_array($category) ? ($category['items'] ?? null) : null;

            if (($name !== null && ! $this->isText($name)) || ! is_array($items) || ! array_is_list($items)) {
                continue;
            }

            $rows = [];

            foreach ($items as $item) {
                $item = $this->item($item);

                if ($item !== null && $count < self::MAX_ITEMS) {
                    $rows[] = $item;
                    $count++;
                }
            }

            if ($rows !== []) {
                $kept[] = ['name' => $name, 'items' => $rows];
            }
        }

        return $kept === [] ? null : ['categories' => $kept, 'as_of' => $asOf];
    }

    /**
     * @return Item|null
     */
    private function item(mixed $item): ?array
    {
        if (! is_array($item) || ! $this->isText($item['name'] ?? null)) {
            return null;
        }

        $price = $item['price_cents'] ?? null;
        $unit = $item['unit'] ?? null;

        if ($price !== null && (! is_int($price) || $price < 0)) {
            return null;
        }

        return [
            'name' => $item['name'],
            'price_cents' => $price,
            'unit' => $this->isText($unit) ? $unit : null,
            'available' => ($item['available'] ?? true) !== false,
        ];
    }

    /** @phpstan-assert-if-true string $value */
    private function isText(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '' && mb_strlen($value) <= 200;
    }

    private function isDate(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}T/', $value) !== 1) {
            return false;
        }

        try {
            new DateTimeImmutable($value);

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
