<?php

namespace App\Mail;

use App\Models\Attendee;
use App\Services\GeocodingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class RegistrationConfirmation extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Attendee $attendee) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "You're registered: {$this->attendee->event->name}",
        );
    }

    public function content(): Content
    {
        $event = $this->attendee->event;
        $geo = app(GeocodingService::class)->resolve((float) $event->latitude, (float) $event->longitude);

        return new Content(
            markdown: 'mail.registration-confirmation',
            with: [
                'attendee' => $this->attendee,
                'event' => $event,
                'timezone' => $geo->timezone ?? 'UTC',
                'location' => $geo->label(),
                'url' => route('events.show', $event),
            ],
        );
    }
}
