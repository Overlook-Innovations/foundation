<?php

namespace Overlook\Foundation\Site\Seo;

/**
 * What one public page says about itself to a crawler, a link preview and an
 * AI agent: its title, its description and where it sits in the site.
 */
final readonly class PageMeta
{
    /**
     * @param  list<array{name: string, path: string}>  $trail  the pages between home and this one, this one last; empty for home
     * @param  string|null  $image  a full address for this page's link preview, in place of the site's own
     */
    public function __construct(
        public string $title,
        public string $description,
        public array $trail = [],
        public bool $indexable = true,
        public string $type = 'WebPage',
        public ?string $image = null,
    ) {}

    /** The tab title: the page, then the business, as app.ts writes it on navigation. */
    public function documentTitle(string $business): string
    {
        return $this->title === $business ? $business : "{$this->title} - {$business}";
    }
}
