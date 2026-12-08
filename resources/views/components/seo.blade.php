@props(['pageNodes' => []])
{{--
    What this page is, from the server, on every request: a failed SSR render
    serves an empty shell, and crawlers, link previews and AI agents read only
    what is here. Pages carry no <Head> of their own. Placed after @vite so the
    SSR render has run.
--}}
@php
    $site = app(\Overlook\Foundation\Site\SiteContent::class);
    $pages = app(\Overlook\Foundation\Site\Seo\SitePages::class);
    $meta = $pages->current(request());
    $business = $site->get('business.name', config('app.name'));
    $canonical = \Overlook\Foundation\Site\Seo\SitePages::url(request()->path());
    $ssrDispatched = app()->bound(\Inertia\Ssr\Gateway::class) && app(\Inertia\Ssr\SsrState::class)->dispatch();
@endphp
{{-- An SSR render writes the title itself, from the shared `seo` prop, so it follows in-app visits. --}}
@unless ($ssrDispatched)
    <title>{{ $meta ? $meta->documentTitle($business) : $business }}</title>
@endunless
@if ($meta)
    <meta name="description" content="{{ $meta->description }}">
@endif
@if ($pages->indexable(request(), $meta))
    <link rel="canonical" href="{{ $canonical }}">
@else
    {{-- Before launch, on the host's own hostname, and on a page that is never
         indexed: kept out of search results, so a pre-launch site cannot compete
         with or confuse the client's Google Business listing. --}}
    <meta name="robots" content="noindex, nofollow">
@endif
<meta property="og:site_name" content="{{ $business }}">
<meta property="og:type" content="website">
<meta property="og:title" content="{{ $meta?->title ?? $business }}">
@if ($meta)
    <meta property="og:description" content="{{ $meta->description }}">
@endif
@if ($meta?->image)
    <meta property="og:image" content="{{ $meta->image }}">
@elseif ($site->get('seo.image'))
    <meta property="og:image" content="{{ \Overlook\Foundation\Site\Seo\SitePages::url($site->get('seo.image')) }}">
@endif
<meta property="og:url" content="{{ $canonical }}">
<meta name="twitter:card" content="summary_large_image">
@if ($site->themeColor())
    <meta name="theme-color" content="{{ $site->themeColor() }}">
@endif
@if ($meta)
    <script type="application/ld+json">{!! json_encode(app(\Overlook\Foundation\Site\Seo\StructuredData::class)->graph($meta, request()->path(), $pageNodes), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endif
