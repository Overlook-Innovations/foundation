<x-mail::message>
# Thanks, {{ $details['name'] }}

We received your request about **{{ $details['service'] }}** and will be in touch shortly.

@if ($phone)
If it is urgent, call us on {{ $phone }}.
@endif

{{ $business }}
</x-mail::message>
