<?php

use App\Support\CityAnchors;

it('finds the nearest city with country and timezone', function () {
    $nyc = CityAnchors::nearest(40.71, -74.00);

    expect($nyc['city'])->toBe('New York')
        ->and($nyc['country'])->toBe('United States')
        ->and($nyc['timezone'])->toBe('America/New_York');
});

it('resolves cities across continents', function () {
    expect(CityAnchors::nearest(35.68, 139.70)['city'])->toBe('Tokyo')
        ->and(CityAnchors::nearest(51.50, -0.12)['city'])->toBe('London')
        ->and(CityAnchors::nearest(-33.87, 151.21)['timezone'])->toBe('Australia/Sydney')
        ->and(CityAnchors::nearest(48.85, 2.35)['timezone'])->toBe('Europe/Paris');
});
