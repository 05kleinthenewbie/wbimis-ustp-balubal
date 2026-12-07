<x-mail::message>
# Laboratory Incident Liability

Hello {{ $recipientName }},

{{ $messageText }}

@if ($description)
**Details:** {{ $description }}
@endif

@if ($amount !== null)
**Assessed amount:** PHP {{ number_format((float) $amount, 2) }}
@endif

<x-mail::button :url="route('notifications.index')">
View Notifications
</x-mail::button>

Please check your notifications or coordinate with the ICT Office regarding this record. Settlement or waiver is recorded by the ICT Administrator.

{{ config('app.name') }}
</x-mail::message>
