<?php

use App\Mail\EventReminder;
use App\Models\Event;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(fn () => Carbon::setTestNow('2026-03-01 10:00:00'));
afterEach(fn () => Carbon::setTestNow());

function eventStartingAt(CarbonInterface $when): Event
{
    return Event::factory()->create(['created_time' => $when->timestamp]);
}

it('queues 3-day and 24-hour reminders only within each window', function () {
    Mail::fake();

    $in3d = eventStartingAt(now()->addHours(72)->addMinutes(20));
    $in24h = eventStartingAt(now()->addHours(24)->addMinutes(20));
    $far = eventStartingAt(now()->addDays(10));

    foreach ([$in3d, $in24h, $far] as $e) {
        $e->attendees()->create(['name' => 'A', 'email' => "a{$e->id}@example.com"]);
    }

    $this->artisan('events:send-reminders')->assertSuccessful();

    Mail::assertQueued(EventReminder::class, 2);
    expect($in3d->attendees()->first()->reminder_3d_sent_at)->not->toBeNull()
        ->and($in24h->attendees()->first()->reminder_24h_sent_at)->not->toBeNull()
        ->and($far->attendees()->first()->reminder_3d_sent_at)->toBeNull()
        ->and($far->attendees()->first()->reminder_24h_sent_at)->toBeNull();
});

it('is idempotent across repeated runs', function () {
    Mail::fake();
    $event = eventStartingAt(now()->addHours(72)->addMinutes(20));
    $event->attendees()->create(['name' => 'A', 'email' => 'a@example.com']);

    $this->artisan('events:send-reminders');
    $this->artisan('events:send-reminders');

    Mail::assertQueued(EventReminder::class, 1);
});
