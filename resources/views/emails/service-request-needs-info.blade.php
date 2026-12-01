<x-mail::message>
# Additional Information Requested

Hello {{ $requesterName }},

Your service request **#{{ $serviceRequestId }}** requires additional information or clarification before the ICT Office can process it.

**Missing Information / Notes:** {{ $infoRequestedNote }}

Please sign in to your account and open your request to update the details and resubmit it for review.

<x-mail::button :url="url('/requests/'.$serviceRequestId)">
Update Service Request
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
