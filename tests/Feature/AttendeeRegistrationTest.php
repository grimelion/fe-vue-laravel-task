<?php

use App\Mail\RegistrationConfirmation;
use App\Models\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

it('registers an attendee and queues a confirmation email', function () {
    Mail::fake();
    $event = Event::factory()->create();

    $this->post(route('events.attendees.store', $event), [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
    ])->assertRedirect();

    expect($event->attendees()->count())->toBe(1);

    Mail::assertQueued(
        RegistrationConfirmation::class,
        fn (RegistrationConfirmation $mail) => $mail->hasTo('ada@example.com')
    );
});

it('validates name and email', function () {
    $event = Event::factory()->create();

    $this->post(route('events.attendees.store', $event), ['name' => '', 'email' => 'not-an-email'])
        ->assertSessionHasErrors(['name', 'email']);

    expect($event->attendees()->count())->toBe(0);
});

it('prevents duplicate registration for the same event', function () {
    Mail::fake();
    $event = Event::factory()->create();
    $event->attendees()->create(['name' => 'First', 'email' => 'dup@example.com']);

    $this->post(route('events.attendees.store', $event), ['name' => 'Second', 'email' => 'dup@example.com'])
        ->assertSessionHasErrors('email');

    expect($event->attendees()->count())->toBe(1);
    Mail::assertNothingQueued();
});
