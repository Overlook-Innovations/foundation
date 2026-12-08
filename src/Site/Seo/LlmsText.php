<?php

namespace Overlook\Foundation\Site\Seo;

use Overlook\Foundation\Site\SiteContent;

/**
 * llms.txt: the business and its pages in plain markdown, written from the
 * same registry as the page heads and the sitemap, so it can state nothing the
 * pages do not.
 */
class LlmsText
{
    public function __construct(private readonly SiteContent $site, private readonly SitePages $pages) {}

    public function render(): string
    {
        $place = $this->site->place();
        $lines = ['# '.$this->site->get('business.name'), '', '> '.$this->site->get('seo.description'), ''];

        foreach (['Phone' => 'business.phone', 'Email' => 'business.email', 'Hours' => 'business.hours'] as $label => $key) {
            if (filled($this->site->get($key))) {
                $lines[] = "- {$label}: ".$this->site->get($key);
            }
        }

        if ($place !== '') {
            $lines[] = "- Based in: {$place}";
        }

        $lines[] = '';
        $lines[] = '## Pages';
        $lines[] = '';

        foreach ($this->pages->sitemap() as $path) {
            $meta = $this->pages->forPath($path);

            if ($meta !== null && $meta->indexable) {
                $lines[] = "- [{$meta->title}](".SitePages::url($path)."): {$meta->description}";
            }
        }

        return implode("\n", $lines)."\n";
    }
}
