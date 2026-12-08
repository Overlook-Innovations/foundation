<?php

namespace Overlook\Foundation\Site\Seo;

use Overlook\Foundation\Site\SiteContent;

/**
 * One schema.org graph per page: the business once, the website, this page and
 * its breadcrumb trail, each pointing at the others by @id on the configured
 * domain. Everything in it comes from content/site.json; nothing is added that
 * the business did not give us.
 */
class StructuredData
{
    public function __construct(private readonly SiteContent $site) {}

    /**
     * @param  list<array<string, mixed>>  $pageNodes  more nodes this page carries, such as an FAQPage
     * @return array<string, mixed>
     */
    public function graph(PageMeta $meta, string $path, array $pageNodes = []): array
    {
        $url = SitePages::url($path);
        $home = SitePages::url('/');
        $trail = [['name' => 'Home', 'path' => '/'], ...$meta->trail];

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                $this->business(),
                [
                    '@type' => 'WebSite',
                    '@id' => $home.'#website',
                    'url' => $home,
                    'name' => $this->site->get('business.name'),
                    'publisher' => ['@id' => $this->businessId()],
                ],
                [
                    '@type' => $meta->type,
                    '@id' => $url.'#webpage',
                    'url' => $url,
                    'name' => $meta->title,
                    'description' => $meta->description,
                    'isPartOf' => ['@id' => $home.'#website'],
                    'about' => ['@id' => $this->businessId()],
                    'breadcrumb' => ['@id' => $url.'#breadcrumb'],
                ],
                [
                    '@type' => 'BreadcrumbList',
                    '@id' => $url.'#breadcrumb',
                    'itemListElement' => array_map(fn (array $crumb, int $index): array => [
                        '@type' => 'ListItem',
                        'position' => $index + 1,
                        'name' => $crumb['name'],
                        'item' => SitePages::url($crumb['path']),
                    ], $trail, array_keys($trail)),
                ],
                ...$pageNodes,
            ],
        ];
    }

    /**
     * A post about one finished job, as an article of the business's own on
     * the page that shows it. The date is when the post was published;
     * when the job was finished is display text and is never written as one.
     *
     * @param  array{title: string, description: string, published_at: string, body: list<string>, images: list<array{src: string, alt: string}>}  $post
     * @return array<string, mixed>
     */
    public function post(array $post, string $path): array
    {
        $url = SitePages::url($path);

        return array_filter([
            '@type' => 'Article',
            '@id' => $url.'#article',
            'headline' => $post['title'],
            'description' => $post['description'],
            'datePublished' => $post['published_at'],
            'image' => array_column($post['images'], 'src'),
            'articleBody' => implode("\n\n", $post['body']),
            'mainEntityOfPage' => ['@id' => $url.'#webpage'],
            'isPartOf' => ['@id' => SitePages::url('/').'#website'],
            'author' => ['@id' => $this->businessId()],
            'publisher' => ['@id' => $this->businessId()],
        ], fn (mixed $value): bool => $value !== '' && $value !== []);
    }

    /**
     * A page's questions as the page itself shows them, and nothing when it
     * shows none: a service page hands these to the seo component.
     *
     * @param  array<string, mixed>  $page  a service page from the content file
     * @return list<array<string, mixed>>
     */
    public function faq(array $page, string $path): array
    {
        $faqs = array_values(array_filter(
            (array) ($page['faqs'] ?? []),
            fn (mixed $faq): bool => is_array($faq) && filled($faq['question'] ?? null) && filled($faq['answer'] ?? null),
        ));

        if ($faqs === []) {
            return [];
        }

        return [[
            '@type' => 'FAQPage',
            '@id' => SitePages::url('/'.ltrim($path, '/')).'#faq',
            'mainEntity' => array_map(fn (array $faq): array => [
                '@type' => 'Question',
                'name' => $faq['question'],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq['answer']],
            ], $faqs),
        ]];
    }

    public function businessId(): string
    {
        return SitePages::url('/').'#business';
    }

    /**
     * The business as its listing would describe it. A street address goes in
     * only when the content file gives one, and no rating, licence or years in
     * business is ever added here.
     *
     * @return array<string, mixed>
     */
    public function business(): array
    {
        $business = (array) $this->site->get('business', []);
        $image = $this->site->get('seo.image');

        return array_filter([
            '@type' => $business['schemaType'] ?? 'LocalBusiness',
            '@id' => $this->businessId(),
            'name' => $business['name'] ?? null,
            'telephone' => ($business['phone'] ?? '') ?: null,
            'email' => ($business['email'] ?? '') ?: null,
            'url' => SitePages::url('/'),
            'logo' => is_string($business['logo'] ?? null) ? SitePages::url($business['logo']) : null,
            'image' => is_string($image) ? SitePages::url($image) : null,
            'priceRange' => $business['priceRange'] ?? null,
            'address' => array_filter([
                '@type' => 'PostalAddress',
                'streetAddress' => $business['street'] ?? null,
                'addressLocality' => $business['city'] ?? null,
                'addressRegion' => $business['state'] ?? null,
                'postalCode' => $business['postalCode'] ?? null,
                'addressCountry' => 'US',
            ]),
            'areaServed' => array_map(
                fn (array $place): array => ['@type' => 'Place', 'name' => trim($place['name'].', '.($business['state'] ?? ''), ', ')],
                (array) $this->site->get('area.places', []),
            ),
            'makesOffer' => array_map(
                fn (array $service): array => [
                    '@type' => 'Offer',
                    'itemOffered' => ['@type' => 'Service', 'name' => $service['title'], 'provider' => ['@id' => $this->businessId()]],
                ],
                (array) $this->site->get('services.items', []),
            ),
            'sameAs' => array_values(array_map(
                fn (array $link): string => (string) $link['url'],
                (array) ($business['social'] ?? []),
            )),
        ], fn (mixed $value): bool => $value !== null && $value !== []);
    }
}
