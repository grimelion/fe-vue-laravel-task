# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project purpose

This is a **coding-test** project (see `CODING_TEST.md`). The deliverable is to build out two
event-browsing pages — `resources/js/pages/Events/VisualOne.vue` and `VisualTwo.vue` — into two
visually distinct layouts, plus end-to-end images, human-readable addresses from lat/lng,
date/location filtering, attendee registration, and confirmation + reminder emails. The two
`Visual*` pages currently ship as empty stubs and are the main thing to implement.

## Stack

Laravel 13 (PHP 8.3+) · Inertia v2 · Vue 3 + TypeScript · Tailwind v4 · Vite. UI components are
shadcn-vue (built on reka-ui) under `resources/js/components/ui` with Lucide icons. Auth is
Laravel Fortify with passkeys (`@laravel/passkeys`) and 2FA. DB is SQLite; queue and cache use the
database driver; mail uses the `log` driver by default.

## Commands

```bash
# Install
composer install
npm install

# Run everything for development (server + queue:listen + pail logs + vite, via concurrently)
composer dev
# ...or individually:
php artisan serve            # http://127.0.0.1:8000
npm run dev                  # Vite dev server / HMR
npm run build                # production asset build

# Lint / format / static analysis
composer lint                # Pint (PHP, --fix)
composer test                # runs Pint check + PHPStan + artisan test (the full gate, locally)
composer types:check         # PHPStan / Larastan
npm run lint                 # ESLint --fix
npm run format               # Prettier
npm run types:check          # vue-tsc
composer ci:check            # what CI runs: lint:check + format:check + types:check + tests

# Tests (PestPHP)
php artisan test
php artisan test tests/Feature/EventListingTest.php          # single file
php artisan test --filter="filters the data endpoint by status"   # single test
./vendor/bin/pest                                            # Pest directly

# Database
php artisan migrate
php artisan migrate:fresh --seed     # reset + reseed
```

### Seeding — read this before seeding

`DatabaseSeeder` calls `EventSeeder`, which defaults to **1,250,000 events (~2.5 GB)**. Always cap
it with the `SEED_ROWS` env var:

```bash
SEED_ROWS=50000 php artisan db:seed --force      # or migrate:fresh --seed
```

`EventSeeder::CHUNK` must stay low enough that `CHUNK * 10 columns` < SQLite's bound-parameter
limit (32766). It is set to **3000**; raising it past ~3270 breaks seeding on SQLite with
"too many SQL variables".

## Architecture

### Inertia request flow

Routes (`routes/web.php`, `routes/settings.php`) → controllers return `Inertia::render('Page', $props)`
→ a Vue page in `resources/js/pages/`. The root Blade template is `resources/views/app.blade.php`.
Which layout wraps a page is decided in `resources/js/app.ts` by the page name prefix
(`auth/*` → AuthLayout, `settings/*` → AppLayout+SettingsLayout, `Welcome` → none, else AppLayout).
Shared props (auth user, app name, sidebar state) come from `app/Http/Middleware/HandleInertiaRequests.php`.

Simple static pages are wired with `Route::inertia(...)` directly in `routes/web.php` (e.g. the
`events.visual1` / `events.visual2` routes that render the two stub pages).

### Wayfinder (generated TS route helpers)

`@laravel/vite-plugin-wayfinder` runs `php artisan wayfinder:generate` during `npm run build`/dev to
emit typed route/action helpers into `resources/js/{actions,routes,wayfinder}`. **These dirs are
gitignored and generated — never edit them by hand.** Because the build shells out to Artisan,
`php` must be on PATH when running Vite, or the build fails in the wayfinder plugin.

### Event domain (the important, non-obvious part)

The `events` table is intentionally **denormalized**: most real event data lives in a JSON
`payload` column, not in dedicated columns.

- Top-level columns: `id` (UUID), `user_id`, `type`, `status`, `created_time`, `latitude`,
  `longitude`. Only `status` is indexed.
- `created_time` is a **UNIX timestamp** representing the event's start time (also mirrored at
  `payload.schedule.starts_at`).
- Title, description, venue, schedule, pricing, location all live inside `payload`
  (`payload.name`, `payload.description`, `payload.venue`, `payload.schedule.{starts_at,ends_at}`,
  `payload.pricing`, `payload.location`). The `Event` model casts `payload` to array and
  `latitude`/`longitude` to float, uses `HasUuids`, and is fully unguarded.

`EventController` has three actions: `index()` renders the `Events/Index` shell;
`data()` returns a paginated JSON page (50/page) **including a `stats` block `{ms, bytes}`** used
for lazy loading and to surface performance; `show()` renders `Events/Show`. `Events/Index.vue`
loads rows client-side via `fetch('/events/data')` + `IntersectionObserver` infinite scroll.

**Performance is a first-class concern** here: the dataset is large by design and the `data()`
endpoint deliberately reports query time and payload size. Keep listing queries paginated/indexed.

### Reverse geocoding hint

`EventSeeder` places events by jittering real city anchor coordinates (US/Canada/Mexico/Europe +
global hubs). Turning lat/lng into a human-readable location is cheap if you map back to the nearest
anchor city + cache, rather than calling an external geocoding API per row.

## Known issues / things to fix (part of the test)

- `Events/Index.vue`: the Filter button calls `aplyFilters` (typo for `applyFilters`), and the
  `from` date filter is sent to the server but `EventController::data()` ignores it. There is no
  location filter yet. Date + location filtering is a requirement to implement.
- Emails (confirmation + 3-day / 24-hour reminders) are unbuilt. `routes/console.php` has no
  schedule yet. Mail is the `log` driver (writes to `storage/logs/laravel.log`); processing queued
  mail needs `php artisan queue:work`.

## Conventions

`AppServiceProvider` sets `CarbonImmutable` as the default date class, prohibits destructive DB
commands in production, and applies strict password rules only in production. The repo enforces
Pint (`pint.json`), Prettier (`.prettierrc`, with the Tailwind class-sorting plugin), and ESLint
with stylistic + import-order rules — run the formatters before considering work done.
