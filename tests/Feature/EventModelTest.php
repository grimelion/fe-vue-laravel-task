<?php

use App\Models\Attendee;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('exposes payload fields via accessors', function () {
    $event = Event::factory()->create([
        'type' => 'concert',
        'created_time' => 1_700_000_000,
        'payload' => [
            'name' => 'Synthwave Night',
            'description' => 'A night of synths',
            'venue' => ['name' => 'The Grand Hall'],
            'schedule' => ['starts_at' => 1_700_000_000, 'ends_at' => 1_700_007_200],
            'pricing' => ['currency' => 'USD', 'min_price' => 42.5],
        ],
    ]);

    expect($event->name)->toBe('Synthwave Night')
        ->and($event->description)->toBe('A night of synths')
        ->and($event->venue)->toBe('The Grand Hall')
        ->and($event->minPrice)->toBe(42.5)
        ->and($event->startsAt)->toBeInstanceOf(CarbonImmutable::class)
        ->and($event->startsAt->timestamp)->toBe(1_700_000_000)
        ->and($event->endsAt->timestamp)->toBe(1_700_007_200);

    expect(count($event->images))->toBeGreaterThanOrEqual(2);
    expect($event->images)->each->toStartWith('/images/events/');
});

it('falls back to created_time when payload schedule is missing', function () {
    $event = Event::factory()->create([
        'created_time' => 1_695_000_000,
        'payload' => ['name' => 'No Schedule'],
    ]);

    expect($event->startsAt->timestamp)->toBe(1_695_000_000)
        ->and($event->endsAt)->toBeNull();
});

it('has many attendees and cascades on delete', function () {
    $event = Event::factory()->create();
    $event->attendees()->create(['name' => 'Ada', 'email' => 'ada@example.com']);

    expect($event->attendees()->count())->toBe(1);

    $event->delete();

    expect(Attendee::count())->toBe(0);
});
