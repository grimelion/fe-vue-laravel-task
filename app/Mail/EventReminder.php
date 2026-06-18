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

class EventReminder extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * @param  '3-day'|'24-hour'  $window
     */
    public function __construct(
        public Attendee $attendee,
        public string $window,
    ) {}

    public function envelope(): Envelope
    {
        $when = $this->window === '24-hour' ? 'tomorrow' : 'in 3 days';

        return new Envelope(
            subject: "Reminder: {$this->attendee->event->name} is {$when}",
        );
    }

    public function content(): Content
    {
        $event = $this->attendee->event;
        $geo = app(GeocodingService::class)->resolve((float) $event->latitude, (float) $event->longitude);

        return new Content(
            markdown: 'mail.event-reminder',
            with: [
                'attendee' => $this->attendee,
                'event' => $event,
                'window' => $this->window,
                'timezone' => $geo->timezone ?? 'UTC',
                'location' => $geo->label(),
                'url' => route('events.show', $event),
            ],
        );
    }
}
