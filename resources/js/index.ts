/**
 * What a client site's pages read from the props this package shares, and the
 * contract the estimate form posts to. Imported through the `@foundation`
 * alias a site's vite.config.ts points at vendor/overlook/foundation/resources/js,
 * so it is compiled by the site's own build and never shipped prebuilt. Nothing
 * here draws anything: how a page looks is the design's.
 */
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

export type GoogleRating = {
    rating: number;
    count: number;
    url: string;
    as_of: string;
};

/**
 * A photo the platform holds, at a full address. Drawn from there, never
 * copied into public/. `video` marks a video's still standing in for a photo
 * on a post sent with videos alone: a page that plays the videos skips it.
 */
export type PostPhoto = { src: string; alt: string; video?: boolean };

/** A video the platform holds, already stripped of where it was filmed, with the still to show before it plays. */
export type PostVideo = { src: string; poster: string };

/** The photos a post page draws beside its videos: every one, less the stills that stand in for a video it plays. */
export function photosBesideVideos(post: Pick<ProjectPost, 'images' | 'videos'>): PostPhoto[] {
    return (post.videos ?? []).length ? post.images.filter((image) => !image.video) : post.images;
}

export type ProjectPost = {
    slug: string;
    title: string;
    description: string;
    service: string;
    town: string;
    /** The slug of the service page this job belongs to. Null unless this site has that page. */
    service_page: string | null;
    /** When the job was finished, as words ("November 2026"). Never a date. */
    completed: string | null;
    published_at: string;
    body: string[];
    images: PostPhoto[];
    /** Absent from a platform older than video. */
    videos?: PostVideo[];
};

/** What a list shows of a post: enough to name and link it, with its first photo. */
export type ProjectPostCard = Pick<
    ProjectPost,
    'slug' | 'title' | 'service' | 'town' | 'service_page' | 'completed'
> & { image: PostPhoto | null };

/**
 * An item on the menu as the business's register sells it. `price_cents` is
 * null when the price is asked at the counter; `unit` names what a per-unit
 * price is for ("lb"). No description: that is the site's own.
 */
export type LiveMenuItem = {
    name: string;
    price_cents: number | null;
    unit: string | null;
    available: boolean;
};

/** A category in the register's own order. `name` is null when the business keeps no categories. */
export type LiveMenuCategory = { name: string | null; items: LiveMenuItem[] };

export type LiveMenu = { categories: LiveMenuCategory[]; as_of: string };

/** A town in the service area with a page of its own. */
export type TownPageLink = { slug: string; name: string };

/** The props every page receives from the package. */
export type FoundationProps = {
    name: string;
    googleRating: GoogleRating | null;
    projectPosts: ProjectPostCard[];
    /** Absent from a package older than live menus. */
    liveMenu?: LiveMenu | null;
    /** Absent from a package older than site settings. */
    siteSettings?: Record<string, unknown>;
    /** Where the map is centred, for directions that agree with it. Absent from a package older than site settings. */
    mapPlace?: string | null;
    /** The towns with a page of their own, at /areas/{slug}. Absent from a package older than town pages. */
    townPages?: TownPageLink[];
    seo: { title: string } | null;
};

/**
 * A value the studio set for this site on the platform, read by its content
 * path (`area.title`), else the one the page imported from content/site.json.
 * The design imports its file at build time, so this is how a setting reaches
 * what the page itself draws; anything the server works out already has it.
 */
export function useSiteSetting<T>(path: string, fallback: T) {
    const page = usePage<Partial<FoundationProps>>();

    return computed<T>(() => {
        let value: unknown = page.props.siteSettings;

        for (const part of path.split('.')) {
            if (value === null || typeof value !== 'object') {
                return fallback;
            }

            value = (value as Record<string, unknown>)[part];
        }

        return value === undefined || value === null ? fallback : (value as T);
    });
}

/** Where the map is centred and directions should lead, else the given fallback. */
export function useMapPlace(fallback: string) {
    const page = usePage<Partial<FoundationProps>>();

    return computed(() => page.props.mapPlace ?? fallback);
}

/**
 * The page for a town in the service area, by the town's name as the content
 * file writes it, or null for one without a page (the business's own town).
 */
export function useTownPages() {
    const page = usePage<Partial<FoundationProps>>();

    return (name: string) => {
        const town = (page.props.townPages ?? []).find((town) => town.name === name);

        return town ? `/areas/${town.slug}` : null;
    };
}

/**
 * Every published post, newest first, as the server shared it with this
 * page. Empty until the platform has published one, and a list of posts with
 * nothing in it should not render.
 */
export function useProjectPosts() {
    const page = usePage<Partial<FoundationProps>>();
    const posts = computed(() => page.props.projectPosts ?? []);

    return {
        posts,
        /** The newest few, for home. */
        recent: computed(() => posts.value.slice(0, 3)),
        /** The posts a service page lists: the jobs filed under it. */
        forService: (slug: string) =>
            computed(() =>
                posts.value.filter((post) => post.service_page === slug),
            ),
    };
}

/** The business's Google rating, or null when there is none to show. */
export function useGoogleRating() {
    const page = usePage<Partial<FoundationProps>>();

    return computed(() => page.props.googleRating ?? null);
}

/** A name as the two sides of a menu are matched on: case, accents, spacing and punctuation aside. */
export function menuKey(name: string): string {
    return name
        .toLowerCase()
        .normalize('NFKD')
        .replace(/[̀-ͯ]/g, '')
        .replace(/&/g, ' and ')
        .replace(/[^a-z0-9]+/g, ' ')
        .trim();
}

/** A live price as a menu prints it: "$11.85", "$8.99 / lb", or null when it is asked at the counter. */
export function formatMenuPrice(
    item: Pick<LiveMenuItem, 'price_cents' | 'unit'>,
): string | null {
    if (item.price_cents === null) {
        return null;
    }

    const amount = `$${(item.price_cents / 100).toFixed(2)}`;

    return item.unit ? `${amount} / ${item.unit}` : amount;
}

/**
 * The menu at the register's prices, or null when there is none to show: the
 * page then draws the menu typed on the site, typed prices and all. A page
 * that draws its typed items asks `item(name, category)` for the live one of
 * the same name, to show its price and whether it is sold out, and keeps its
 * own description. It comes back null when the register does not sell it, or
 * sells two of that name that differ and the category does not tell them
 * apart, so a typed price is never swapped for another item's.
 */
export function useLiveMenu() {
    const page = usePage<Partial<FoundationProps>>();
    const menu = computed(() => page.props.liveMenu ?? null);
    const byName = computed(() => {
        const items = new Map<
            string,
            { category: string; item: LiveMenuItem }[]
        >();

        for (const category of menu.value?.categories ?? []) {
            for (const item of category.items) {
                const key = menuKey(item.name);
                items.set(key, [
                    ...(items.get(key) ?? []),
                    { category: menuKey(category.name ?? ''), item },
                ]);
            }
        }

        return items;
    });

    const same = (a: LiveMenuItem, b: LiveMenuItem): boolean =>
        a.price_cents === b.price_cents &&
        a.unit === b.unit &&
        a.available === b.available;

    return {
        menu,
        item: (name: string, category?: string): LiveMenuItem | null => {
            let found = byName.value.get(menuKey(name)) ?? [];

            if (category !== undefined && found.length > 1) {
                const inCategory = found.filter(
                    (entry) => entry.category === menuKey(category),
                );
                found = inCategory.length ? inCategory : found;
            }

            const first = found[0]?.item ?? null;

            return first && found.every((entry) => same(entry.item, first))
                ? first
                : null;
        },
    };
}

/**
 * The estimate form's contract with EstimateFormRequest. A design names its
 * inputs with these and spreads the attributes onto its <Form>, and changes
 * nothing else about what is posted.
 */
export const estimateForm = {
    fields: [
        'name',
        'email',
        'phone',
        'city',
        'service',
        'message',
        'texts_ok',
    ] as const,
    /** What to clear after a successful send: everything but the service chosen. */
    resetOnSuccess: [
        'name',
        'email',
        'phone',
        'city',
        'message',
        'texts_ok',
    ],
    /** Tells the Overlook beacon this form's handler reports its hidden fields, so it may add them. */
    formAttributes: { 'data-overlook-fields': '' },
    /** Hidden from people, irresistible to bots. Render it inside an element with aria-hidden and off-screen. */
    honeypot: {
        id: 'website',
        name: 'website',
        type: 'text',
        tabindex: -1,
        autocomplete: 'off',
    },
} as const;

export type EstimateField = (typeof estimateForm.fields)[number];
