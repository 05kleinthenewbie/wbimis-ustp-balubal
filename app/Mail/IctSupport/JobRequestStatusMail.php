<?php

namespace App\Mail\IctSupport;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class JobRequestStatusMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $recipientName,
        public string $formNumber,
        public string $subjectLine,
        public string $headline,
        public string $bodyMessage,
        public string $actionUrl,
        public string $actionLabel = 'View Job Request',
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->subjectLine,
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.ict-support.job-request-status',
            with: [
                'recipientName' => $this->recipientName,
                'formNumber' => $this->formNumber,
                'headline' => $this->headline,
                'bodyMessage' => $this->bodyMessage,
                'actionUrl' => $this->actionUrl,
                'actionLabel' => $this->actionLabel,
            ],
        );
    }

    /**
     * @return array<int, mixed>
     */
    public function attachments(): array
    {
        return [];
    }
}
