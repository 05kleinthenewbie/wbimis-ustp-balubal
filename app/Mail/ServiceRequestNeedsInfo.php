<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ServiceRequestNeedsInfo extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $requesterName,
        public int $serviceRequestId,
        public string $infoRequestedNote,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Service Request #'.$this->serviceRequestId.' Needs Additional Information',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.service-request-needs-info',
            with: [
                'requesterName' => $this->requesterName,
                'serviceRequestId' => $this->serviceRequestId,
                'infoRequestedNote' => $this->infoRequestedNote,
            ],
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
