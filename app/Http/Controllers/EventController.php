<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\GeocodedLocation;
use App\Services\GeocodingService;
use App\Support\CityAnchors;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class EventController extends Controller
{
    /** Above this many events in view, the map aggregates into grid clusters instead of individual markers. */
    private const MARKER_MODE_MAX = 500;

    public function __construct(private readonly GeocodingService $geocoder) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Events/Index', [
            'filters' => [
                'status' => $request->status,
                'from' => $request->input('from', '2023-01-01'),
            ],
            'statuses' => ['draft', 'published', 'cancelled', 'sold_out'],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $start = microtime(true);

        $events = $this->applyFilters(Event::query(), $request)
            ->withCount('attendees')
            ->orderByDesc('created_time')
            ->paginate(50)
            ->withQueryString();

        $data = $this->present(collect($events->items()));

        return response()->json([
            'data' => $data,
            'current_page' => $events->currentPage(),
            'last_page' => $events->lastPage(),
            'total' => $events->total(),
            'stats' => [
                'ms' => (int) round((microtime(true) - $start) * 1000),
                'bytes' => strlen((string) json_encode($data)),
            ],
        ]);
    }

    public function mapData(Request $request): JsonResponse
    {
        $s = (float) $request->input('s', -90);
        $n = (float) $request->input('n', 90);
        $w = (float) $request->input('w', -180);
        $e = (float) $request->input('e', 180);
        $zoom = max(0, min(20, (int) $request->input('zoom', 2)));

        $base = $this->applyFilters(Event::query(), $request)
            ->whereBetween('latitude', [min($s, $n), max($s, $n)])
            ->whereBetween('longitude', [min($w, $e), max($w, $e)]);

        $total = (clone $base)->count();

        // Few enough to show individually (with full detail for the side panel).
        if ($total <= self::MARKER_MODE_MAX) {
            $events = (clone $base)->orderByDesc('created_time')->get();

            return response()->json([
                'mode' => 'markers',
                'total' => $total,
                'markers' => $this->markers($events),
            ]);
        }

        // Otherwise aggregate every in-view event into a zoom-sized grid, so the
        // payload stays tiny no matter how large the dataset is. Halving the step
        // each zoom makes a cell split cleanly into 4 child cells (quadtree), and
        // each cluster sits on the *centroid* of its events (AVG) rather than the
        // cell centre — so bubbles stay put and subdivide smoothly as you zoom,
        // instead of snapping to shifting grid points.
        $step = 360 / (2 ** ($zoom + 1));
        $cells = (clone $base)
            ->selectRaw('AVG(latitude) as avg_lat, AVG(longitude) as avg_lng, COUNT(*) as cnt')
            ->groupByRaw('CAST((latitude + 90) / ? AS INTEGER), CAST((longitude + 180) / ? AS INTEGER)', [$step, $step])
            ->toBase()
            ->get();

        $clusters = $cells->map(fn ($c) => [
            'lat' => round((float) $c->avg_lat, 6),
            'lng' => round((float) $c->avg_lng, 6),
            'count' => (int) $c->cnt,
        ])->values();

        return response()->json([
            'mode' => 'clusters',
            'total' => $total,
            'clusters' => $clusters,
        ]);
    }

    /**
     * @param  Collection<int, Event>  $events
     * @return Collection<int, array<string, mixed>>
     */
    private function markers(Collection $events): Collection
    {
        $locations = $this->geocoder->resolveMany(
            $events->map(fn (Event $event) => [$event->latitude, $event->longitude])
        );

        return $events->map(function (Event $event) use ($locations): array {
            $key = $this->geocoder->keyFor($event->latitude, $event->longitude);
            $loc = $key !== null ? $locations->get($key) : null;

            return $this->markerRow($event, $loc);
        })->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function markerRow(Event $event, ?GeocodedLocation $loc): array
    {
        return [
            'id' => $event->id,
            'lat' => $event->latitude,
            'lng' => $event->longitude,
            'name' => $event->name,
            'description' => $event->description,
            'status' => $event->status,
            'starts_at' => $event->starts_at?->toIso8601String(),
            'timezone' => $loc !== null ? ($loc->timezone ?? 'UTC') : 'UTC',
            'location' => $loc !== null ? $loc->label() : 'Unknown location',
            'image' => $event->images[0] ?? null,
        ];
    }

    public function show(Event $event): Response
    {
        $event->loadCount('attendees');

        return Inertia::render('Events/Show', [
            'event' => $this->present(collect([$event]))->first(),
        ]);
    }

    /**
     * @param  Builder<Event>  $query
     * @return Builder<Event>
     */
    private function applyFilters(Builder $query, Request $request): Builder
    {
        $status = $request->string('status')->toString();
        $from = $request->string('from')->toString();
        $to = $request->string('to')->toString();
        $location = $request->string('location')->toString();

        return $query
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($from !== '', fn ($q) => $q->where('created_time', '>=', Carbon::parse($from, 'UTC')->startOfDay()->timestamp))
            ->when($to !== '', fn ($q) => $q->where('created_time', '<=', Carbon::parse($to, 'UTC')->endOfDay()->timestamp))
            ->when($location !== '', function ($q) use ($location) {
                $anchors = CityAnchors::matching($location);

                if ($anchors === []) {
                    $q->whereRaw('1 = 0'); // unknown location → no results

                    return;
                }

                // OR of small bounding boxes around each matched city (uses the lat/lng index).
                $q->where(function ($w) use ($anchors) {
                    foreach ($anchors as $a) {
                        $w->orWhere(fn ($b) => $b
                            ->whereBetween('latitude', [$a['lat'] - 0.6, $a['lat'] + 0.6])
                            ->whereBetween('longitude', [$a['lng'] - 0.6, $a['lng'] + 0.6]));
                    }
                });
            });
    }

    /**
     * @param  Collection<int, Event>  $events
     * @return Collection<int, array<string, mixed>>
     */
    private function present(Collection $events): Collection
    {
        $locations = $this->geocoder->resolveMany(
            $events->map(fn (Event $event) => [$event->latitude, $event->longitude])
        );

        return $events->map(function (Event $event) use ($locations): array {
            $key = $this->geocoder->keyFor($event->latitude, $event->longitude);
            $loc = $key !== null ? $locations->get($key) : null;

            return $this->transform($event, $loc);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function transform(Event $event, ?GeocodedLocation $loc): array
    {
        return [
            'id' => $event->id,
            'type' => $event->type,
            'status' => $event->status,
            'latitude' => $event->latitude,
            'longitude' => $event->longitude,
            'name' => $event->name,
            'description' => $event->description,
            'venue' => $event->venue,
            'min_price' => $event->min_price,
            'starts_at' => $event->starts_at?->toIso8601String(),
            'ends_at' => $event->ends_at?->toIso8601String(),
            'timezone' => $loc !== null ? ($loc->timezone ?? 'UTC') : 'UTC',
            'location' => $loc !== null ? $loc->label() : 'Unknown location',
            'images' => $event->images,
            'attendees_count' => (int) ($event->attendees_count ?? 0),
        ];
    }
}
