<?php

use App\Jobs\GeocodeLocation;
use App\Models\GeocodedLocation;
use App\Services\GeocodingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

it('caches a coarse location and queues enrichment on miss', function () {
    Queue::fake();

    $loc = app(GeocodingService::class)->resolve(40.7128, -74.0060);

    expect($loc->city)->toBe('New York')
        ->and($loc->timezone)->toBe('America/New_York')
        ->and($loc->source)->toBe('offline')
        ->and(GeocodedLocation::count())->toBe(1);

    Queue::assertPushed(GeocodeLocation::class, 1);
});

it('serves from cache without re-dispatching on a hit', function () {
    Queue::fake();
    $svc = app(GeocodingService::class);

    $svc->resolve(40.7128, -74.0060);
    $svc->resolve(40.71281, -74.00599); // same rounded coordinate

    expect(GeocodedLocation::count())->toBe(1);
    Queue::assertPushed(GeocodeLocation::class, 1);
});

it('enriches the cache row via nominatim in the job', function () {
    Http::fake(['*' => Http::response([
        'display_name' => '20 W 34th St, New York, NY',
        'address' => ['city' => 'New York', 'country' => 'United States'],
    ], 200)]);

    $loc = GeocodedLocation::create([
        'lat' => 40.713, 'lng' => -74.006, 'city' => 'New York',
        'country' => 'United States', 'timezone' => 'America/New_York',
        'display_name' => 'New York, United States', 'source' => 'offline',
    ]);

    (new GeocodeLocation($loc->id, 40.7128, -74.0060))->handle();

    expect($loc->fresh()->display_name)->toBe('20 W 34th St, New York, NY')
        ->and($loc->fresh()->source)->toBe('nominatim');
});

it('keeps the coarse record when nominatim fails', function () {
    Http::fake(['*' => Http::response('', 500)]);

    $loc = GeocodedLocation::create([
        'lat' => 1.0, 'lng' => 2.0, 'city' => 'X', 'country' => 'Y',
        'timezone' => 'UTC', 'display_name' => 'X, Y', 'source' => 'offline',
    ]);

    (new GeocodeLocation($loc->id, 1.0, 2.0))->handle();

    expect($loc->fresh()->source)->toBe('offline');
});

it('resolves many coordinates keyed by rounded coordinate', function () {
    Queue::fake();

    $result = app(GeocodingService::class)->resolveMany([
        [40.7128, -74.0060],
        [35.6762, 139.6503],
        [null, null],
    ]);

    expect($result)->toHaveCount(2)
        ->and($result->get('40.713,-74.006')->city)->toBe('New York')
        ->and($result->get('35.676,139.65')->city)->toBe('Tokyo');
});
