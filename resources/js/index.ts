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

/** The props every page receives from the package. */
export type FoundationProps = {
    name: string;
    googleRating: GoogleRating | null;
    projectPosts: ProjectPostCard[];
    seo: { title: string } | null;
};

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
