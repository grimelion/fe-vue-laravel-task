<?php

namespace App\Jobs;

use App\Models\GeocodedLocation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;

/**
 * Refines a coarse (offline) geocode cache row into a precise street address
 * via Nominatim, respecting its usage policy (descriptive User-Agent, low rate
 * — one lookup per distinct rounded coordinate, run off the request path).
 */
class GeocodeLocation implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(
        public int $locationId,
        public float $lat,
        public float $lng,
    ) {}

    public function handle(): void
    {
        $location = GeocodedLocation::find($this->locationId);
        if ($location === null || $location->source === 'nominatim') {
            return;
        }

        try {
            $response = Http::withHeaders([
                'User-Agent' => (string) config('services.nominatim.user_agent'),
            ])->timeout(10)->get(rtrim((string) config('services.nominatim.url'), '/').'/reverse', [
                'lat' => $this->lat,
                'lon' => $this->lng,
                'format' => 'jsonv2',
                'zoom' => 14,
                'addressdetails' => 1,
            ]);

            $name = $response->ok() ? $response->json('display_name') : null;
            if (! is_string($name) || $name === '') {
                return; // keep the coarse record
            }

            $address = (array) ($response->json('address') ?? []);
            $location->update([
                'display_name' => $name,
                'city' => $address['city'] ?? $address['town'] ?? $address['village'] ?? $location->city,
                'country' => $address['country'] ?? $location->country,
                'source' => 'nominatim',
            ]);
        } catch (\Throwable $e) {
            report($e); // leave the coarse offline label in place
        }
    }
}
