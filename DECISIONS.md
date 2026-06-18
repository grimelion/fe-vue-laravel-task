# Decisions

A short note on the choices made for the Event Visuals task. Full design/plan live in
`docs/event-visuals-design.md` and `docs/event-visuals-plan.md`.

## Two layouts

- **Event Visuals 1 — card grid** (`resources/js/pages/Events/VisualOne.vue`): responsive grid,
  infinite scroll, skeletons, staggered entrance animation.
- **Event Visuals 2 — interactive map** (`VisualTwo.vue`): Leaflet with **server-side grid
  aggregation** — cluster counts when zoomed out, individual markers (slide-in detail panel) when
  zoomed in; panning/zooming reloads the viewport.

Two genuinely different browsing paradigms (list vs. spatial); the map also showcases the
geocoding/location work naturally.

## Images (end-to-end, local, ≥2 per event)

Events have no images and the dataset is large, so per-event uploads don't make sense. A pool of 12
locally-served SVGs lives in `public/images/events`, and `App\Support\EventImages` maps each event
to **2–3 deterministic picks** (hash of the id, first biased by category). End-to-end (disk → model
accessor → API → UI), served locally (no external/hotlinked URLs), and free to scale to the whole
seeded dataset with zero extra DB rows.

## Addresses (lat/lng → human-readable) — 2-tier

- **Instant, offline:** `App\Support\CityAnchors` maps coordinates to the nearest major city
  (name, country, **timezone**). Cached in `geocoded_locations`.
- **Precise, async:** on a cache miss a queued `App\Jobs\GeocodeLocation` calls **Nominatim**
  (descriptive User-Agent, one lookup per distinct rounded coordinate) and upgrades the cache row.

The request path never makes a network call, which keeps it fast and within Nominatim's usage
policy. Coordinates are rounded to 3 dp (~110 m) so nearby events share one cache row.

## Date & time (global events)

Stored/handled as UTC; **displayed in each event's local timezone**, derived from its coordinates
via the offline city table (Nominatim doesn't return timezones). The frontend formats with
`Intl.DateTimeFormat({ timeZone })` and shows the TZ label, so a Tokyo event always reads in JST.

## Filtering

`/events/data` filters by **status**, **date range** (`from`/`to` on `created_time`) and
**location** (free text → matching anchor cities → bounding boxes, using the lat/lng index). This
also fixes a planted bug on the reference page: the `from` filter was sent but ignored server-side,
and the Filter button called a misspelled `aplyFilters`.

## Attendees & emails

- **Public registration** (name + email) — matches "let people register interest"; no login needed.
  Unique per event, rate-limited.
- **Confirmation** email queued on registration (`RegistrationConfirmation`).
- **Reminders** at 3 days and 24 hours before, via the scheduled `events:send-reminders` command
  (hourly). Idempotent through `reminder_3d_sent_at` / `reminder_24h_sent_at` columns, so re-runs
  never double-send. Mail uses the `log` driver in dev; process the queue with `php artisan queue:work`.

## Performance (built for the seeded dataset)

- Listing paginated (50/page). The map **aggregates server-side**: above 500 events in view it
  returns zoom-sized grid-cell cluster counts, below that individual markers. The payload stays
  tiny regardless of dataset size (all 50k events render as ~13 clusters in ~0.5 KB) yet every
  event is represented; clusters break into markers as you zoom in.
- Indexes added on `events.created_time` and `(latitude, longitude)`.
- Geocoding cached + resolved in one batched query per page; no N+1 (`withCount('attendees')`).
- `/events/data` returns `{ ms, bytes }` load stats (kept from the scaffold) and the grid surfaces
  them.

## Data model

Real event fields live in the JSON `payload`, exposed via `Event` accessors
(`name`, `description`, `venue`, `starts_at`, `ends_at`, `min_price`, `images`). New tables:
`attendees` and the `geocoded_locations` cache.

## Notable fixes

- **SQLite bound-parameter limit:** the seeder inserted 4000 rows × 10 columns = 40 000 params,
  over SQLite's 32 766 cap, so it failed on a stock SQLite build. Lowered `EventSeeder::CHUNK` to
  3000. Also tidied a few pre-existing type-safety issues in the seeder/factory so the whole
  `composer test` (Pint + PHPStan level 7 + Pest) passes.
- **Coordinate jitter:** the seeder scattered events ±0.5° (~55 km) around each city, which put
  many out at sea / in neighbouring towns and mislabelled their geocoded city. Tightened to ±0.05°
  (~5 km) so events stay in the metro area (verified: ≤ ~7.8 km from the city centre).
- **Event detail page** (`Events/Show.vue`) rebuilt as a semantic article (single `<h1>`, `<dl>`
  details, `<meta name="description">`) for the new transformed payload; page banners are
  `<section>` (not a second `<header>`), card titles are `<h3>`, and each page carries an SEO
  description.

## Trade-offs / scope

- Map **tiles** come from OpenStreetMap (external) — inherent to maps; the "local images" rule
  targets event images, which remain local.
- Images are placeholders (as allowed); the pipeline supports real images if swapped in.
- Nominatim enrichment is best-effort and async; the offline label/timezone always render.

## Quality gate

`composer test` (Pint, PHPStan level 7, 68 Pest tests) and the JS gate (`npm run lint:check`,
`types:check`, `format:check`, `build`) all pass.
