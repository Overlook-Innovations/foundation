{{-- The platform's text-us widget, which draws nothing outside a preview until the client has texting. --}}
@if (config('foundation.site.text_widget') && config('foundation.site.key'))
    <script async src="{{ config('foundation.site.text_widget') }}" data-key="{{ config('foundation.site.key') }}"></script>
@endif
