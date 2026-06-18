# Event Visuals Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:executing-plans (inline) — implement task-by-task, TDD, checkpoints. Steps use `- [ ]`.

**Goal:** Build two distinct event-browsing pages (card grid + map) with local images, geocoded addresses, event-local times, date/location filters, and attendee registration with confirmation + reminder emails — on the existing seeded dataset.

**Architecture:** Laravel 13 + Inertia v2 + Vue 3/TS. Event data stays in the JSON `payload`, exposed via model accessors. Addresses resolved 2-tier (offline nearest-city instant + queued Nominatim cached). Images derived deterministically from a local pool. Frontend shares a `useEvents` composable + components across both pages.

**Tech Stack:** PHP 8.5, Laravel 13, Pest 4, Inertia v2, Vue 3, Tailwind v4, reka-ui, vue-sonner, Leaflet (+ markercluster).

## Global Constraints

- PHP `^8.3` (running 8.5); SQLite DB.
- Event display fields live in `payload`; `created_time` is a UNIX timestamp (event start).
- Images served **locally only** (no external/hotlinked URLs); ≥2 per event.
- Tailwind for styling; tasteful animations only.
- Build for the seeded dataset as-is (50k+); keep queries paginated/indexed.
- Mail driver `log` in dev; queue driver `database` (process with `queue:work`).
- `EventSeeder::CHUNK` ≤ 3000 (SQLite 32766 bound-param limit).
- Run with PATH incl. scoop shims + `PHPRC` set; Wayfinder build needs `php` on PATH.

---

### Task 0: Local image pool + asset helper

**Files:**
- Create: `public/images/events/*.svg` (12 category-themed placeholders)
- Create: `app/Support/EventImages.php`
- Test: `tests/Unit/EventImagesTest.php`

**Interfaces:**
- Produces: `EventImages::for(string $id, string $category): array<string>` → 2–3 local URLs like `/images/events/concert-01.svg`.

- [ ] Generate 12 themed SVGs (gradient + category label), one+ per category, committed locally.
- [ ] `EventImages::for()` returns 2–3 deterministic picks (crc32 of id), first biased by category, all under `/images/events/`.
- [ ] Test: returns ≥2; all start with `/images/events/`; deterministic for same id; varies across ids.

---

### Task 1: Data model (attendees, geocode cache, indexes, Event accessors)

**Files:**
- Create migrations: `..._create_attendees_table.php`, `..._create_geocoded_locations_table.php`, `..._add_indexes_to_events_table.php`
- Create: `app/Models/Attendee.php`
- Modify: `app/Models/Event.php`
- Test: `tests/Feature/EventModelTest.php`, `tests/Feature/AttendeeModelTest.php`

**Interfaces:**
- Produces:
  - `attendees`: `id, event_id(uuid,fk,cascade), name, email, reminder_3d_sent_at?, reminder_24h_sent_at?, timestamps`, `unique(event_id,email)`.
  - `geocoded_locations`: `id, lat, lng, city, country, display_name, timezone, source, timestamps`, `unique(lat,lng)`.
  - `Event::attendees()` hasMany; accessors `name, description, venue, startsAt(Carbon), endsAt(Carbon), minPrice, images(array)`.
  - `Attendee::event()` belongsTo; fillable `name,email`; cast reminder cols datetime.

- [ ] Write migrations (lat/lng `decimal(10,7)`; index `created_time`, composite `(latitude,longitude)`).
- [ ] `Event` accessors read `payload` (`name`, `description`, `payload.venue.name`, `schedule.starts_at`→`Carbon::createFromTimestamp`, `pricing.min_price`); `images` → `EventImages::for($this->id,$this->type)`.
- [ ] `Attendee` model + `Event::attendees()`.
- [ ] Tests: accessor values from a known payload; `startsAt` is Carbon; images ≥2; attendee unique constraint throws on dup; cascade delete.
- [ ] `php artisan migrate:fresh` then re-seed `SEED_ROWS=50000`.

---

### Task 2: Geocoding + timezone

**Files:**
- Create: `app/Support/CityAnchors.php`, `app/Services/GeocodingService.php`, `app/Jobs/GeocodeLocation.php`, `app/Models/GeocodedLocation.php`
- Modify: `config/services.php` (nominatim user-agent/base), `.env.example`
- Test: `tests/Unit/CityAnchorsTest.php`, `tests/Feature/GeocodingServiceTest.php`

**Interfaces:**
- Produces:
  - `CityAnchors::nearest(float $lat,float $lng): array{city,country,timezone,lat,lng}`.
  - `GeocodingService::resolve(float $lat,float $lng): GeocodedLocation` (cache→coarse seed + dispatch job).
  - `GeocodingService::resolveMany(iterable $coords): Collection` keyed by `"lat,lng"` (rounded 3dp) — batch for listings.
  - `GeocodeLocation::handle()` calls Nominatim, updates row `display_name`, `source='nominatim'`.

- [ ] `CityAnchors`: curated `[lat,lng,city,country,tz]` (superset of seeder anchors, ~80 cities). `nearest` = min squared-distance.
- [ ] `GeocodingService::resolve`: round 3dp; `firstOrCreate` cache; on create seed coarse from `CityAnchors` + `dispatch(GeocodeLocation)`.
- [ ] `resolveMany`: one `whereIn` over rounded coords; create missing coarse rows in bulk; dispatch jobs for misses.
- [ ] `GeocodeLocation`: `Http::withHeaders(User-Agent)->get(nominatim reverse)`, parse address; on failure keep coarse (log).
- [ ] Tests (`Queue::fake`, `Http::fake`): nearest returns expected city; resolve caches + dispatches once; second call hits cache (no dispatch); job updates display_name; HTTP failure leaves coarse.

---

### Task 3: Listing + map API (filters, perf)

**Files:**
- Modify: `app/Http/Controllers/EventController.php`, `routes/web.php`
- Test: `tests/Feature/EventListingTest.php` (extend)

**Interfaces:**
- Produces:
  - GET `/events/data` params: `page,status,from,to,location` → `{data[], current_page,last_page,total, stats{ms,bytes}}`; each row adds `name,starts_at(ISO),timezone,location,images,attendees_count`.
  - GET `/events/map-data` params: `n,s,e,w,status,from,to,location` → `{markers[]{id,lat,lng,name,starts_at,location,images},total,capped(bool)}`.

- [ ] Refactor `loadListing`: `when(from)` `where created_time >=`, `when(to)` `<=`, `when(location)` join/`whereIn id` from `geocoded_locations` city/country LIKE OR `CityAnchors` match; `withCount('attendees')`; map page rows through a `EventResource`-style transform incl. `GeocodingService::resolveMany`.
- [ ] `mapData`: `whereBetween latitude [s,n]`, `longitude [w,e]` + filters; `limit(500)`; `capped = total>500`.
- [ ] Add routes (`events.map`).
- [ ] Tests: `from`/`to` filter correct (fixes ignored `from`); `location` filters; `map-data` respects bbox + cap; transform includes name/location/images/attendees_count.

---

### Task 4: Registration + emails + reminders

**Files:**
- Create: `app/Http/Controllers/AttendeeController.php`, `app/Http/Requests/StoreAttendeeRequest.php`, `app/Mail/RegistrationConfirmation.php`, `app/Mail/EventReminder.php`, `app/Console/Commands/SendEventReminders.php`, mail views in `resources/views/mail/`
- Modify: `routes/web.php`, `routes/console.php`
- Test: `tests/Feature/AttendeeRegistrationTest.php`, `tests/Feature/EventRemindersTest.php`

**Interfaces:**
- Produces:
  - POST `/events/{event}/attendees` (name,email) → 201/redirect + flash; throttled `6,1`.
  - `RegistrationConfirmation(Attendee)` ShouldQueue; `EventReminder(Attendee,string $window)` ShouldQueue.
  - `events:send-reminders` command; scheduled hourly.

- [ ] `StoreAttendeeRequest`: `name required|string|max:255`, `email required|email|max:255`, unique per event (rule on `attendees` where event_id).
- [ ] `store`: create attendee; `Mail::to($email)->queue(new RegistrationConfirmation($a))`; return.
- [ ] Mailables + blade views (title, when in event tz, location, link).
- [ ] `SendEventReminders`: for window 3d=[now+72h, now+73h), 24h=[now+24h, now+25h) on `startsAt`; eager attendees where `reminder_*_sent_at` null; queue `EventReminder`; mark column; chunk events.
- [ ] Schedule `->command('events:send-reminders')->hourly()` in `routes/console.php`.
- [ ] Tests (`Mail::fake`, `freezeTime`): register queues confirmation; dup email rejected (422); reminders pick correct window, idempotent (2nd run sends 0), marks sent.

---

### Task 5: Frontend shared (composable, lib, components)

**Files:**
- Create: `resources/js/composables/useEvents.ts`, `resources/js/lib/formatEvent.ts`, `resources/js/components/events/{EventImage,EventCard,EventFilters,RegisterDialog}.vue`
- Modify: `resources/js/types/index.ts` (Event types)

**Interfaces:**
- Produces:
  - `useEvents()` → `{rows, loading, filters, total, hasMore, loadMore, applyFilters, reset}`.
  - `formatEventDate(iso,tz)`, `formatPrice(n,currency)`.
  - `<EventCard :event>`, `<EventImage :images>` (carousel), `<EventFilters v-model:filters>`, `<RegisterDialog :event>`.

- [ ] Types: `EventRow { id,name,starts_at,timezone,location,images[],attendees_count,type,status,latitude,longitude }`.
- [ ] `useEvents`: fetch `/events/data` w/ filters, infinite scroll, dedupe pages.
- [ ] `formatEvent`: `Intl.DateTimeFormat(..., {timeZone:tz})` + label.
- [ ] Components with Tailwind + reka-ui; `RegisterDialog` posts to attendees endpoint, vue-sonner toast on success/error.

---

### Task 6: Visual 1 — card grid

**Files:** Modify `resources/js/pages/Events/VisualOne.vue`

- [ ] Grid layout (responsive cols), `EventFilters` bar (date range + location), `EventCard` list via `useEvents`, infinite-scroll sentinel.
- [ ] Animations: staggered fade-in (Vue `<TransitionGroup>` / tw-animate), skeleton loaders while loading, card hover.
- [ ] Manual verify: filters change result; register flow works (mail logged).

---

### Task 7: Visual 2 — map

**Files:** Create `resources/js/composables/useLeaflet.ts`; modify `resources/js/pages/Events/VisualTwo.vue`, `package.json`

- [ ] `npm i leaflet leaflet.markercluster @types/leaflet` → re-audit (npm audit + grep new pkgs).
- [ ] Map with OSM tiles; fetch `/events/map-data` on move/zoom + filters; cluster markers; click → slide-in panel (EventImage, details, RegisterDialog); "capped" notice.
- [ ] Animations: panel slide-in, marker cluster transitions.
- [ ] Manual verify: pan reloads viewport; marker → panel → register.

---

### Task 8: Polish, fix planted bug, DECISIONS.md, full gate

**Files:** Modify `resources/js/pages/Events/Index.vue` (fix `aplyFilters`→`applyFilters` + wire `from`); create `DECISIONS.md`

- [ ] Fix the `aplyFilters` typo + ignored `from` on the reference page.
- [ ] `DECISIONS.md`: layouts, deterministic images, 2-tier geocoding, tz-from-coords, public registration, reminder idempotency, perf, SQLite chunk fix.
- [ ] Run gate: `composer test` (pint+phpstan+pest), `npm run lint`, `npm run types:check`, `npm run build`. All green.
- [ ] Manual smoke: both pages load against 50k dataset; record listing `{ms,bytes}`.

## Self-Review

- **Spec coverage:** images(T0,T1,T5), addresses/geocoding(T2,T3), event-local time(T1,T5), filters date+location(T3,T5,T6,T7), two distinct layouts(T6,T7), Tailwind+animations(T5–T7), attendees+confirmation(T4), reminders 3d/24h(T4), perf(T1,T3), decisions note(T8) — all mapped.
- **Placeholders:** none; tricky code specified where non-obvious.
- **Type consistency:** `EventRow`/marker shapes match controller transform (T3↔T5); `GeocodingService.resolveMany` keying `"lat,lng"` 3dp consistent (T2↔T3).
