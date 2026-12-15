# overlook/foundation

The conventions Overlook Innovations applies to every application it builds,
and everything a client's marketing site does that is not its design.

Every client site is its own repository and its own Laravel Cloud application,
designed for that business. What is the same on all of them (where an estimate
request goes, the Google rating, posts about finished jobs, the page head,
the sitemap, robots.txt, llms.txt, edge caching) lives here, so a fix is a
version bump on every site rather than the same edit made forty times.

Public on purpose: a client handed one of these repositories must be able to
run `composer install` without a credential from the studio, and a site's build
on Laravel Cloud needs no token to fetch it.

## What belongs here, and what does not

Sorted by who owns the file. Getting this wrong is how the template this
replaced went stale.

| Tier | Contents | Mechanism |
|------|----------|-----------|
| A | Runtime behaviour — object storage disks, the review widget, the analytics beacon, a marketing site's features | `FoundationServiceProvider`. Configuration set at boot, never a published file. |
| B | Repo furniture with no upstream — `renovate.json`, editor config, CI | Published stubs. Safe to copy wholesale, because nothing in Laravel owns them. |
| C | Edits to framework-owned files — `.env` additions | `overlook:install`, idempotently. Every entry is a debt; move it to Tier A when you can. |

**Never publish a file Laravel ships.** A published `config/filesystems.php`
freezes that file at whatever the framework shipped the day it was copied — the
same drift the template had, on a smaller surface and harder to notice, because
the repository still looks freshly generated.

## A client marketing site

Switched on by the application having a content file, `content/site.json`
(or wherever `FOUNDATION_SITE_CONTENT` points). A product or a custom build
without one gets none of what follows, and behaves exactly as it did on 0.5.

What the package does by itself once the file is there:

- **Routes** `sitemap.xml`, `robots.txt` and `llms.txt` (named `sitemap`,
  `robots`, `llms`), closed until launch and on any host but `APP_URL`'s.
- **Shared Inertia props** `name`, `googleRating`, `projectPosts`, `liveMenu`, `siteSettings`, `mapPlace`, `townPages` and `seo`.
- **Site settings.** The studio keeps values for a site on the platform (Site page → Site settings), laid out like
  `content/site.json`. `SiteSettings` reads them with the site key (five minutes, last good for a day) and `SiteContent`
  lays them over the file, so the map, titles and search details change without a deploy. The design imports its file at
  build time, so a value it draws itself reads `useSiteSetting('area.title', site.area.title)`. Never secrets.
  A site's own `HandleInertiaRequests` is merged over them.
- **Town pages.** With `area.townPages: true`, every town in `area.places` but the business's own gets a page at
  `/areas/{town}-{state}` (the site routes it and draws it; `SiteContent::townPages()`, `SitePages::forTown()`,
  `ProjectPosts::cardsInTown()`). A town page is noindex and out of the sitemap until a job finished in that town is
  published, because before that it differs from the next town's page by its name alone, which search engines treat as
  a doorway. `area.townTitle` words its title, with `{town}` for "Southside, AR".
- **Mail** goes out under the business's name when `MAIL_FROM_NAME` is empty.
- **Cookie-free first visits.** On a live site, a first visit (no cookie) is
  answered without `Set-Cookie`. With `FOUNDATION_EDGE_CACHE_SECONDS` above zero
  it also gets `s-maxage`, so Laravel Cloud's edge can hold the page; that stays
  off until it is known whether a deploy clears the edge. The forms in `foundation.site.public_forms` (default `contact`) are
  exempt from CSRF, because that visitor has no session to hold a token.
- **Version.** Every call to the platform carries `X-Overlook-Foundation`, so
  the studio can see which sites a rollout has not reached.

What a site wires in, which is all its design decides:

```blade
{{-- resources/views/app.blade.php --}}
<head>
    @vite(...)
    <x-inertia::head />
    <x-foundation::seo :page-nodes="$pageNodes ?? []" />
</head>
<body>
    <x-foundation::preview-bar>{{-- the design's own switches, if any --}}</x-foundation::preview-bar>
    <x-inertia::app />
    <x-foundation::text-widget />
</body>
```

```php
// The estimate form: the package delivers it, the site says thanks its own way.
public function store(EstimateFormRequest $request, DeliverEstimate $deliver): RedirectResponse
{
    $deliver->handle($request);

    Inertia::flash('toast', ['type' => 'success', 'message' => 'Thanks — we got it.']);

    return to_route('contact');
}
```

| Class | For |
|-------|-----|
| `Site\SiteContent` | The content file, with the platform's settings over it: `get()`, `serviceOptions()`, `servicePage()`, `townPages()`, `redirectFor()`, `mapEmbedUrl(place, zoom)`, `mapPlace()`, `themeColor()` |
| `Site\Leads\EstimateFormRequest`, `Site\Leads\DeliverEstimate` | The estimate form's fields, and getting it to the business exactly once: the platform forwards it, or the site mails `ESTIMATE_RECIPIENT` |
| `Site\GoogleRating` | The rating the platform last read, or the one typed into the content file |
| `Site\ProjectPosts` | Posts about finished jobs, from the platform, with no deploy |
| `Site\LiveMenu` | A restaurant's menu at its Clover register's prices, read by the platform hourly; null for every other site |
| `Site\Seo\SitePages` | The one list of public pages. `add()` names a page a design adds, `use()` sets a record's meta, `forService()` / `forTown()` / `forPost()` / `forProjects()` |
| `Site\Seo\StructuredData` | The JSON-LD graph, plus `faq()` and `post()` nodes a page hands to the seo component |

The TypeScript side is `resources/js/index.ts`: the shared props' types,
`useProjectPosts()`, `useGoogleRating()`, `useLiveMenu()` with `formatMenuPrice()`, `useSiteSetting()`, `useMapPlace()`, `useTownPages()`, and `estimateForm` (field names,
honeypot, the beacon's attribute). A site aliases it in `vite.config.ts`:

```ts
resolve: { alias: { '@foundation': path.resolve(__dirname, 'vendor/overlook/foundation/resources/js') } }
```

It is compiled by the site's own build; the package ships no bundle.

Every variable comes from the studio's provisioner (`ConfigureEnvironment`):
`OVERLOOK_SITE_KEY`, `OVERLOOK_SITE_URL`, `OVERLOOK_ANALYTICS_KEY`,
`OVERLOOK_LEADS_SECRET`, `OVERLOOK_LEADS_URL`, `OVERLOOK_PREVIEW`,
`OVERLOOK_TEXT_WIDGET_URL`, `GOOGLE_MAPS_EMBED_KEY`, `SITE_INDEXABLE`. Rename
one on either side without the other and that feature quietly stops.

## The storage contract

The studio's provisioner attaches Cloudflare R2 buckets to two disks by name,
`private` and `media`. Cloud replaces each entry wholesale at runtime from the
`LARAVEL_CLOUD_DISK_CONFIG` blob it hands the container, so the application only
has to declare the names — which `FoundationServiceProvider` does.

Rename either and buckets attach to a disk nothing writes to. The nightly
`Upstream` workflow checks both still resolve.

Declaring an `s3` disk is only half of it, which is why this package requires
`league/flysystem-aws-s3-v3` rather than leaving it to the application. Without
the adapter Cloud refuses the very first deploy — "your application has an
attached bucket but is missing the package" — and a build that got that far has
already created the repository, the application and the buckets.

## The client review widget

The studio's provisioner connects an environment, mints a key, and writes two
variables into the application's environment: `OVERLOOK_REVIEW_KEY`, which names
the environment a report is filed against, and `OVERLOOK_REVIEW_URL`, the address
the widget is served from. This package turns them into the script tag that loads
it, appended to the closing body tag of every HTML response.

Two variables rather than one because there is no address to hardcode. The widget
is served by whichever installation of the studio's application provisioned this
site, which a deployed site has no other way to learn.

Injected by middleware rather than offered as a Blade component, because there
is no layout to put a component in. Applications are generated by the Laravel
installer across five starter kits and the studio never edits the result, so a
tag placed by hand would reach the next project and none already built — the
drift this package exists to avoid, in a new place.

**A production site never carries it.** The provisioner withholds both variables
from a production environment and refuses the switch that would connect one, and
this package refuses to inject when `APP_ENV` is `production` regardless of what
it was given. Three locks, because the widget is a launcher in the corner of
every page and the people looking at a live site are the client's own visitors.
`FOUNDATION_REVIEW_ENABLED=false` switches it off on a staging site that does
have a key.

Both variable names are a contract with the provisioner, which builds them from
its own `OVERLOOK_REVIEW_INJECTION_ENV_VAR` and `OVERLOOK_REVIEW_INJECTION_URL_ENV_VAR`.
Rename one on either side without the other and the widget silently stops
appearing. The studio's `feedback:verify-widget` command fetches a deployed site
and reports whether the tag is really there, which is the only check that the two
halves still agree — it looks for both the address and the key, since one address
serves every site the studio hosts.

## Upstream drift

Applications are generated from whatever the Laravel installer ships that day,
deliberately unpinned. The cost of that is an upstream release breaking
provisioning without anything here changing, so `.github/workflows/upstream.yml`
runs nightly against every starter kit the studio offers.

A red build there on a Tuesday morning is the whole point. Without it the first
report comes from a client watching a provision fail.

## Releasing

Tag a version; sites pick it up when the studio's rollout bumps their lock
file. A site on `^1.0` takes every 1.x. A change that makes a site edit its own
code is a 2.0.

## Handing a project to a client

Nothing to do. The package is public and carries no credentials, so a client
who takes over a repository keeps installing it like any other dependency.

## Rolling a release out

`bin/foundation-rollout` moves every client site already on 1.x to the newest
release its constraint allows. It runs as a dry run unless given `--push`, takes
`--repos a,b` for a canary wave, and stops at the first site whose tests or SSR
build fail. A push to a client repository's `main` is a release, because its
staging and live environments both deploy from it. A site still on 0.x is
skipped: moving it to 1.x deletes its own copies of what this package provides.
