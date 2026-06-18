<?php

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

it('renders the events listing shell without authentication', function () {
    $this->get(route('events.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Events/Index')
            ->has('statuses', 4)
        );
});

it('returns a transformed json page with load stats', function () {
    Event::factory()->create([
        'type' => 'concert',
        'status' => 'published',
        'created_time' => 1_700_000_000,
        'latitude' => 40.7128,
        'longitude' => -74.0060,
        'payload' => [
            'name' => 'NYC Show',
            'description' => 'A great show',
            'venue' => ['name' => 'The Grand'],
            'schedule' => ['starts_at' => 1_700_000_000, 'ends_at' => 1_700_007_200],
            'pricing' => ['min_price' => 25],
        ],
    ]);

    $this->getJson(route('events.data'))
        ->assertOk()
        ->assertJsonStructure([
            'data' => [['id', 'name', 'description', 'location', 'timezone', 'starts_at', 'images', 'attendees_count', 'latitude', 'longitude', 'min_price']],
            'current_page', 'last_page', 'total', 'stats' => ['ms', 'bytes'],
        ])
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.name', 'NYC Show')
        ->assertJsonPath('data.0.timezone', 'America/New_York')
        ->assertJsonPath('data.0.location', 'New York, United States')
        ->assertJsonPath('data.0.attendees_count', 0);
});

it('filters the data endpoint by status', function () {
    Event::factory()->create(['status' => 'published']);
    Event::factory()->create(['status' => 'cancelled']);

    $this->getJson(route('events.data', ['status' => 'cancelled']))
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.status', 'cancelled');
});

it('filters by date range, honoring "from" (previously ignored)', function () {
    $early = Event::factory()->create(['created_time' => Carbon::parse('2024-01-01', 'UTC')->timestamp]);
    $late = Event::factory()->create(['created_time' => Carbon::parse('2025-01-01', 'UTC')->timestamp]);

    $this->getJson(route('events.data', ['from' => '2024-06-01']))
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.id', $late->id);

    $this->getJson(route('events.data', ['to' => '2024-06-01']))
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.id', $early->id);
});

it('filters by location name', function () {
    Event::factory()->create(['latitude' => 40.71, 'longitude' => -74.00]); // New York
    Event::factory()->create(['latitude' => 35.68, 'longitude' => 139.70]); // Tokyo

    $this->getJson(route('events.data', ['location' => 'Tokyo']))
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.location', 'Tokyo, Japan');
});

it('returns individual markers when few events are in bounds', function () {
    Event::factory()->create(['latitude' => 40.71, 'longitude' => -74.00]); // inside
    Event::factory()->create(['latitude' => 35.68, 'longitude' => 139.70]); // outside

    $res = $this->getJson(route('events.map-data', ['s' => 40, 'n' => 41, 'w' => -75, 'e' => -73, 'zoom' => 8]))
        ->assertOk()
        ->assertJsonPath('mode', 'markers')
        ->assertJsonPath('total', 1);

    expect($res->json('markers'))->toHaveCount(1);
});

it('aggregates into grid clusters when many events are in bounds', function () {
    $user = User::factory()->create();
    Event::factory()->count(520)->for($user)->create(['latitude' => 40.71, 'longitude' => -74.00]);

    $res = $this->getJson(route('events.map-data', ['s' => -90, 'n' => 90, 'w' => -180, 'e' => 180, 'zoom' => 2]))
        ->assertOk()
        ->assertJsonPath('mode', 'clusters')
        ->assertJsonPath('total', 520);

    $clusters = $res->json('clusters');
    expect($clusters)->not->toBeEmpty()
        ->and(array_sum(array_column($clusters, 'count')))->toBe(520);
});

it('renders the two visualization pages and the dashboard', function () {
    $this->get(route('events.visual1'))->assertOk();
    $this->get(route('events.visual2'))->assertOk();
    $this->get(route('dashboard'))->assertOk();
});

it('shows an event detail page with its transformed data', function () {
    $event = Event::factory()->create([
        'latitude' => 48.8566,
        'longitude' => 2.3522,
        'payload' => ['name' => 'Paris Expo', 'schedule' => ['starts_at' => 1_700_000_000]],
    ]);

    $this->get(route('events.show', $event))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Events/Show')
            ->where('event.id', $event->id)
            ->where('event.name', 'Paris Expo')
            ->where('event.timezone', 'Europe/Paris')
        );
});
