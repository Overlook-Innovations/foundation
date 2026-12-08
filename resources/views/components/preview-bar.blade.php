{{--
    Staging only: tells the client they are looking at a preview. A design puts
    its own switches (layouts, logos) in the slot. Anything a layout pins to the
    window should start below var(--preview-bar).
--}}
@if (config('foundation.site.preview'))
    <div data-preview-bar style="position:sticky;top:0;z-index:50;padding:6px 16px;background:#101a24;color:#f3ede1;font:500 13px/1.4 system-ui,sans-serif;text-align:center">
        Preview of your new site. It is not live yet, and search engines cannot see it.
        {{ $slot }}
    </div>
    <script>
        (() => {
            const bar = document.querySelector('[data-preview-bar]');
            const measure = () => document.documentElement.style.setProperty('--preview-bar', `${bar.offsetHeight}px`);
            measure();
            addEventListener('resize', measure);
        })();
    </script>
@endif
