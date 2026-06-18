<?php

namespace App\Services;

use App\Jobs\GeocodeLocation;
use App\Models\GeocodedLocation;
use App\Support\CityAnchors;
use Illuminate\Support\Collection;

/**
 * Two-tier reverse geocoder.
 *
 * Tier 1 (synchronous, offline): nearest anchor city gives an instant
 * "City, Country" label and the timezone, cached in `geocoded_locations`.
 * Tier 2 (async): a queued job refines the cache row with a precise Nominatim
 * address. The hot request path never makes a network call.
 *
 * Coordinates are rounded to 3 dp (~110m) so nearby events share one cache row.
 */
class GeocodingService
{
    public const PRECISION = 3;

    public function resolve(float $lat, float $lng): GeocodedLocation
    {
        return $this->resolveMany([[$lat, $lng]])->first() ?? $this->coarse($lat, $lng);
    }

    /**
     * Resolve many coordinates at once (one query + bulk coarse-fill of misses).
     *
     * @param  iterable<array{0:float|null,1:float|null}>  $coords
     * @return Collection<string, GeocodedLocation> keyed by "lat,lng" (rounded)
     */
    public function resolveMany(iterable $coords): Collection
    {
        $wanted = [];
        foreach ($coords as [$lat, $lng]) {
            if ($lat === null || $lng === null) {
                continue;
            }
            $rlat = round((float) $lat, self::PRECISION);
            $rlng = round((float) $lng, self::PRECISION);
            $wanted[$this->key($rlat, $rlng)] = [$rlat, $rlng, (float) $lat, (float) $lng];
        }

        $resolved = GeocodedLocation::query()
            ->whereIn('lat', array_map(fn ($w) => $w[0], $wanted))
            ->whereIn('lng', array_map(fn ($w) => $w[1], $wanted))
            ->get()
            ->keyBy(fn (GeocodedLocation $l) => $this->key($l->lat, $l->lng));

        foreach ($wanted as $k => [$rlat, $rlng, $lat, $lng]) {
            if (! $resolved->has($k)) {
                $resolved->put($k, $this->coarse($lat, $lng));
            }
        }

        return $resolved;
    }

    public function keyFor(?float $lat, ?float $lng): ?string
    {
        if ($lat === null || $lng === null) {
            return null;
        }

        return $this->key(round($lat, self::PRECISION), round($lng, self::PRECISION));
    }

    /**
     * Create (or fetch) the instant offline cache row and queue precise enrichment.
     */
    private function coarse(float $lat, float $lng): GeocodedLocation
    {
        $anchor = CityAnchors::nearest($lat, $lng);

        $location = GeocodedLocation::firstOrCreate(
            ['lat' => round($lat, self::PRECISION), 'lng' => round($lng, self::PRECISION)],
            [
                'city' => $anchor['city'],
                'country' => $anchor['country'],
                'timezone' => $anchor['timezone'],
                'display_name' => $anchor['city'].', '.$anchor['country'],
                'source' => 'offline',
            ],
        );

        if ($location->wasRecentlyCreated) {
            GeocodeLocation::dispatch($location->id, $lat, $lng);
        }

        return $location;
    }

    private function key(float $lat, float $lng): string
    {
        return $lat.','.$lng;
    }
}
