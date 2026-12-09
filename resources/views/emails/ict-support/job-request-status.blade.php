<x-mail::message>
# {{ $headline }}

Hi {{ $recipientName }},

{{ $bodyMessage }}

**Reference Form:** {{ $formNumber }}

<x-mail::button :url="$actionUrl">
{{ $actionLabel }}
</x-mail::button>

Thanks,<br>
{{ config('app.name') }} ICT Services Unit
</x-mail::message>
