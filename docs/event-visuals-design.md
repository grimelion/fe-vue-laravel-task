# Event Visuals — Design Spec

Date: 2026-06-18
Source requirements: `CODING_TEST.md`

## Goal

Build two visually distinct event-browsing pages on top of the existing seeded dataset:
- **Event Visuals 1** — responsive **card grid**.
- **Event Visuals 2** — interactive **map**.

Plus the cross-cutting requirements: local images (≥2/event), human-readable addresses from
lat/lng, event-local date/time, date + location filtering, attendee registration with confirmation
+ reminder emails, Tailwind styling, tasteful animations. Built for the realistic dataset
(50k events locally; the seeder scales far higher).

## Approved decisions

| Topic | Decision |
|---|---|
| Layouts | Visual 1 = card grid, Visual 2 = Leaflet map with clustering |
| Time/timezone | Store/compute in UTC; **display in the event's local timezone derived from coordinates** (offline nearest-city table), with a TZ label |
| Geocoding | **2-tier**: offline nearest-city for instant "City, Country" + timezone; **Nominatim (queued, cached)** for precise address |
| Images | **Deterministic local pool** — ~12 category-themed files in `public/images/events/`; `Event::images` returns 2–3 per event chosen by id hash |
| Registration | **Public** form (name + email), no auth required |
| Map markers | Viewport bounding-box query, **capped/clustered** (~500 markers) + total count |

## Data model changes

Three migrations (no `event_images` table — images are derived):

1. **`attendees`**
   - `id`, `event_id` (FK → events.id uuid, cascade delete), `name`, `email`,
     `reminder_3d_sent_at` (nullable), `reminder_24h_sent_at` (nullable), timestamps.
   - `unique(event_id, email)` — prevents double registration.
   - `Event hasMany attendees`; `Attendee belongsTo event`.

2. **`geocoded_locations`** (cache)
   - `id`, `lat`, `lng` (rounded to 3 dp), `city`, `country`, `display_name`, `timezone`,
     `source` (offline|nominatim), timestamps. `unique(lat, lng)`.

3. **`events` indexes** — add `created_time` and composite `(latitude, longitude)`.
   (`status` is already indexed.)

## Event model accessors (read from JSON `payload`)

`name`, `description`, `venue`, `startsAt`/`endsAt` (Carbon from `created_time` /
`payload.schedule`), `minPrice`, `images` (array of 2–3 local URLs), `location` (resolved address
string), `timezone`. Keep existing casts (`payload`→array, lat/lng→float, HasUuids).

## Images (end-to-end, local, ≥2/event)

- Pool of ~12 royalty-free, category-themed JPGs committed under `public/images/events/`.
- `Event::getImagesAttribute()` returns 2–3 deterministic picks (hash of `id`), first pick biased
  by `type`/category. URLs are local (`/images/events/...`).
- Rendered by a shared `EventImage` carousel in both layouts.
- Rationale: satisfies "support end to end, ≥2/event, reuse placeholders, served locally" while
  scaling to 50k rows with zero extra DB rows or external requests.

## Geocoding & timezone

- `app/Support/CityAnchors.php` — curated list of major cities `[lat, lng, city, country, tz]`
  (superset of the seeder's anchors). `nearest($lat,$lng)` returns the closest city.
- `GeocodingService`:
  - `resolve($lat,$lng)`: round to 3 dp → look up `geocoded_locations`. On hit, return it.
    On miss, synchronously seed a coarse record from `CityAnchors` (instant City/Country + tz) and
    dispatch `GeocodeLocation` job.
  - `GeocodeLocation` (queued): calls Nominatim reverse endpoint with a descriptive `User-Agent`,
    honors ~1 req/s, updates the cache row with precise `display_name`. Failures leave the coarse
    record in place (graceful degradation).
- Timezone always comes from `CityAnchors` (Nominatim doesn't return tz). Event-local times are
  formatted with this tz.

## Backend endpoints

- `EventController::data()` (GET `/events/data`) — refactor `loadListing`:
  - Filters: `status`, `from`/`to` (date range on `created_time` — **fixes the currently-ignored
    `from`**), `location` (city/country `LIKE`, or bounding box for the map).
  - Eager-load `attendees_count`; resolve cached locations for the page; keep 50/page +
    `{ms, bytes}` stats.
- `EventController::mapData()` (GET `/events/map-data`) — bounding-box (`n,s,e,w`) + same filters,
  capped to ~500 rows, returns markers + `total`.
- `AttendeeController::store` (POST `/events/{event}/attendees`) — validate `name`,`email`;
  `unique(event_id,email)`; throttle; create; dispatch `RegistrationConfirmation` (queued);
  return JSON / Inertia flash.

## Emails & scheduling

- `RegistrationConfirmation` mailable (ShouldQueue) — on registration.
- `EventReminder` mailable (ShouldQueue) with `$window` ('3-day' | '24-hour').
- `events:send-reminders` console command, scheduled hourly in `routes/console.php`:
  - 3-day window: events starting in [72h, 73h); 24-hour window: [24h, 25h) — relative to run time.
  - Skips attendees already marked (`reminder_3d_sent_at` / `reminder_24h_sent_at`); marks after
    dispatch → **idempotent**.
- Dev uses `MAIL_MAILER=log` (nothing leaves); `queue:work` processes the queue.

## Frontend

Shared (`resources/js`):
- `composables/useEvents.ts` — filters state, fetch `/events/data`, pagination/infinite scroll,
  loading/error.
- `components/events/EventCard.vue`, `EventImage.vue` (carousel), `EventFilters.vue`
  (date range + location), `RegisterDialog.vue` (reka-ui dialog + vue-sonner toast).
- `lib/formatEvent.ts` — event-local datetime + price/currency formatting.

Pages:
- `Events/VisualOne.vue` — card grid: responsive columns, staggered fade-in, skeleton loaders,
  hover motion, infinite scroll, filter bar.
- `Events/VisualTwo.vue` — Leaflet map (`leaflet` + `leaflet.markercluster`): clustered markers
  from `/events/map-data`; click → slide-in side panel (image, details, register); pan/zoom reloads
  viewport; filter bar.

New npm deps: `leaflet`, `leaflet.markercluster` (+ `@types/leaflet`). Re-audited after install.
Map tiles use OpenStreetMap (external tiles are inherent to maps; the "local images" rule targets
event images, which remain local).

## Performance

- Paginated (50) listing; bounding-box + cap for map; new indexes on `created_time` and
  `(latitude, longitude)`.
- Geocoding cached + async; no per-request external calls on the hot path.
- No N+1: `withCount('attendees')`, derived images, batched location cache lookup.

## Testing (Pest)

- `data()` filters: status, date-range (incl. `from` fix), location.
- Registration: validation, uniqueness, confirmation mail queued (`Mail::fake`).
- Reminders command: correct 3-day/24h selection, idempotency, marks sent (`Mail::fake`, time
  travel).
- GeocodingService: cache hit/miss, coarse fallback, job dispatched (`Queue::fake`).
- Image accessor: ≥2 URLs, all local.
- Both visual pages render (Inertia smoke tests).

## Deliverable note

`DECISIONS.md` at repo root (the task's "short note on decisions"): layouts, deterministic images,
2-tier geocoding, tz-from-coords, public registration, reminder idempotency, perf choices, and the
SQLite seeder chunk fix (32766 bound-param limit).

## Out of scope

Per-event image uploads; rendering all 50k markers at once; real SMTP; auth-gated registration;
unrelated refactors.
