<?php

namespace App\Console\Commands;

use App\Mail\EventReminder;
use App\Models\Event;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

class SendEventReminders extends Command
{
    protected $signature = 'events:send-reminders';

    protected $description = 'Queue 3-day and 24-hour reminder emails to event attendees (idempotent).';

    public function handle(): int
    {
        $now = Carbon::now();

        $this->dispatchWindow('3-day', 'reminder_3d_sent_at', $now->copy()->addDays(3), $now->copy()->addDays(3)->addHour());
        $this->dispatchWindow('24-hour', 'reminder_24h_sent_at', $now->copy()->addDay(), $now->copy()->addDay()->addHour());

        return self::SUCCESS;
    }

    /**
     * Queue reminders for events starting within [$from, $to) whose attendees
     * haven't been reminded for this window yet, then mark them as sent.
     *
     * @param  '3-day'|'24-hour'  $window
     */
    private function dispatchWindow(string $window, string $column, Carbon $from, Carbon $to): void
    {
        $count = 0;

        Event::query()
            ->whereBetween('created_time', [$from->timestamp, $to->timestamp])
            ->whereHas('attendees', fn ($q) => $q->whereNull($column))
            ->with(['attendees' => fn ($q) => $q->whereNull($column)])
            ->chunkById(100, function ($events) use ($window, $column, &$count) {
                foreach ($events as $event) {
                    foreach ($event->attendees as $attendee) {
                        Mail::to($attendee->email)->queue(new EventReminder($attendee, $window));
                        $attendee->{$column} = now();
                        $attendee->save();
                        $count++;
                    }
                }
            });

        $this->info("{$window}: queued {$count} reminder(s).");
    }
}
