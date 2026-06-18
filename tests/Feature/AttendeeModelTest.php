<?php

use App\Models\Attendee;
use App\Models\Event;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('prevents duplicate email for the same event', function () {
    $event = Event::factory()->create();
    $event->attendees()->create(['name' => 'A', 'email' => 'dup@example.com']);
    $event->attendees()->create(['name' => 'B', 'email' => 'dup@example.com']);
})->throws(QueryException::class);

it('allows the same email across different events', function () {
    $e1 = Event::factory()->create();
    $e2 = Event::factory()->create();
    $e1->attendees()->create(['name' => 'A', 'email' => 'same@example.com']);
    $e2->attendees()->create(['name' => 'A', 'email' => 'same@example.com']);

    expect(Attendee::count())->toBe(2);
});
