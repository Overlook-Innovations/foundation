<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Client review
    |--------------------------------------------------------------------------
    |
    | The review widget a client annotates the site with. The studio's
    | provisioner connects an environment, mints a key, and writes both the key
    | and the address the widget is served from into this application's
    | environment; this package turns them into the tag that loads it. Neither
    | half is any use without the other.
    |
    | Two variables rather than one, because the widget is served by whichever
    | installation of the studio's application provisioned this site — which a
    | deployed site has no other way to learn. There is no address to hardcode.
    |
    | Absent on a production site, which is never connected for review. The
    | middleware treats that as the normal case and does nothing, and refuses
    | outright when APP_ENV says production — see InjectReviewWidget.
    |
    | Read here rather than in the middleware on purpose. A site that has run
    | config:cache does not load its .env at all, so an env() call at request
    | time would return null and the widget would vanish in production while
    | continuing to work everywhere it was tested. Reading it in a config file
    | bakes the resolved value into the cache instead.
    |
    | Both names are a contract with the provisioner, which builds them from its
    | own OVERLOOK_REVIEW_INJECTION_ENV_VAR and _URL_ENV_VAR. Renaming one in
    | one place without the other silently stops the widget appearing.
    |
    */

    'review' => [
        'key' => env('OVERLOOK_REVIEW_KEY'),
        'url' => env('OVERLOOK_REVIEW_URL'),

        /** An escape hatch for a site that must be looked at without the widget. */
        'enabled' => env('FOUNDATION_REVIEW_ENABLED', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Analytics
    |--------------------------------------------------------------------------
    |
    | The studio's first-party page-view beacon on a live site. The provisioner
    | writes both values into a production environment when the studio has
    | analytics switched on; without both, nothing is injected. Read here, not
    | at request time, for the config:cache reason given above.
    |
    */

    'analytics' => [
        'key' => env('OVERLOOK_ANALYTICS_KEY'),
        'url' => env('OVERLOOK_ANALYTICS_URL'),

        /** For a client who does not want their visitors counted. */
        'enabled' => env('FOUNDATION_ANALYTICS_ENABLED', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Client marketing site
    |--------------------------------------------------------------------------
    |
    | Everything a client's marketing site does that is not its design: the
    | estimate form's delivery, the Google rating, posts about finished jobs,
    | the page head, the sitemap, robots.txt and llms.txt. Active only when the
    | application has a content file; an application without one (a product,
    | a custom build) behaves exactly as it did before these existed.
    |
    | Every variable is written by the studio's provisioner, which names them
    | in its ConfigureEnvironment step. Renaming one here without renaming it
    | there silently switches the feature off.
    |
    */

    'site' => [

        /** Null means content/site.json under the application's base path, resolved at request time so a cached config carries no build path. */
        'content' => env('FOUNDATION_SITE_CONTENT'),

        /** Names this environment to the platform when the server asks it for the rating or the posts. */
        'key' => env('OVERLOOK_SITE_KEY'),
        'url' => env('OVERLOOK_SITE_URL'),

        /**
         * False until the client agrees to go live, so a pre-launch deploy fails
         * safe: every page says noindex and robots.txt shuts crawlers out. True
         * only on the approved domain, with APP_URL on it; any other host still
         * says noindex.
         */
        'indexable' => (bool) env('SITE_INDEXABLE', false),

        /** Staging only: the client-preview bar, and no edge caching. */
        'preview' => (bool) env('OVERLOOK_PREVIEW', false),

        'text_widget' => env('OVERLOOK_TEXT_WIDGET_URL'),

        /** The studio's one key, restricted to the Maps Embed API. Unset, no map unless the content file pastes one. */
        'maps_key' => env('GOOGLE_MAPS_EMBED_KEY'),

        /** Staging has no analytics key, so the site key names it there. */
        'leads' => [
            'key' => env('OVERLOOK_ANALYTICS_KEY', env('OVERLOOK_SITE_KEY')),
            'secret' => env('OVERLOOK_LEADS_SECRET'),
            'url' => env('OVERLOOK_LEADS_URL'),
        ],

        /**
         * Where an estimate request is mailed when the platform did not forward
         * it. No default on purpose: a fallback address would send a new
         * client's leads to whoever it was copied from.
         */
        'estimate_recipient' => env('ESTIMATE_RECIPIENT'),

        /**
         * Paths whose POST is accepted without a CSRF token. A public page is
         * served without a cookie so the edge can cache it, which leaves a
         * visitor with no session for a token to belong to. The honeypot and
         * the route's throttle are what stand in front of these instead.
         */
        'public_forms' => ['contact'],

        /**
         * How long the edge may hold a public page; zero, the default, holds
         * none. Off until it is known whether a deploy clears the edge: held
         * HTML names the previous build's asset files, which a deploy removes.
         */
        'edge_cache_seconds' => (int) env('FOUNDATION_EDGE_CACHE_SECONDS', 0),
    ],

];
