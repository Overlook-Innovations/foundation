<x-mail::message>
# New estimate request

**{{ $details['name'] }}** asked about **{{ $details['service'] }}**.

<x-mail::panel>
{{ $details['message'] }}
</x-mail::panel>

- **Phone:** {{ $details['phone'] }}
- **Email:** {{ $details['email'] }}
@if (! empty($details['city']))
- **City:** {{ $details['city'] }}
@endif
@if ($details['texts_ok'])
- **Texts:** OK to text about this request
@endif

<x-mail::button :url="'tel:'.preg_replace('/\D+/', '', $details['phone'])">
Call {{ $details['name'] }}
</x-mail::button>

Thanks,<br>
{{ config('mail.from.name') }}
</x-mail::message>
