<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { CalendarRangeIcon, MapIcon } from '@lucide/vue';
import { nextTick, onMounted, ref, watch } from 'vue';
import EventCard from '@/components/events/EventCard.vue';
import EventFilters from '@/components/events/EventFilters.vue';
import { Skeleton } from '@/components/ui/skeleton';
import { useEvents } from '@/composables/useEvents';
import { useVirtualGrid } from '@/composables/useVirtualGrid';

const statuses = ['draft', 'published', 'cancelled', 'sold_out'];

const { filters, rows, total, loading, loadedOnce, loadMore, applyFilters, reset } = useEvents();

const scroller = ref<HTMLElement | null>(null);
const { columns, totalHeight, offsetY, visibleItems, measure, scrollToTop } = useVirtualGrid(scroller, rows, {
    onReachEnd: loadMore,
});

// Re-measure the row height once real cards exist / the dataset changes.
watch(() => rows.value.length, () => nextTick(measure));

function applyAndScroll(): void {
    scrollToTop();
    applyFilters();
}

function resetAndScroll(): void {
    scrollToTop();
    reset();
}

onMounted(() => loadMore());
</script>

<template>
    <Head title="Events — Grid">
        <meta
            name="description"
            content="Browse events worldwide in a card grid. Filter by date and location, see local times, and register your interest."
        />
    </Head>

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <!-- Banner (section, not a second <header> landmark) -->
        <section
            aria-labelledby="events-grid-title"
            class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-violet-600 via-fuchsia-600 to-rose-500 p-6 text-white sm:p-8"
        >
            <div class="relative z-10 flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="text-sm font-medium text-white/80">Browse events</p>
                    <h1 id="events-grid-title" class="mt-1 text-2xl font-bold sm:text-3xl">Discover what's happening</h1>
                    <p class="mt-1 text-sm text-white/80">
                        {{ total !== null ? `${total.toLocaleString()} events worldwide` : 'Loading events…' }}
                    </p>
                </div>
                <Link
                    href="/events-visual-2"
                    class="inline-flex items-center gap-2 rounded-lg bg-white/15 px-4 py-2 text-sm font-medium backdrop-blur transition-colors hover:bg-white/25"
                >
                    <MapIcon class="size-4" />
                    Map view
                </Link>
            </div>
            <div class="pointer-events-none absolute -right-10 -top-10 size-48 rounded-full bg-white/10 blur-2xl" />
        </section>

        <EventFilters :filters="filters" :statuses="statuses" @apply="applyAndScroll" @reset="resetAndScroll" />

        <h2 class="sr-only">Event results</h2>

        <!-- Initial skeletons -->
        <div v-if="loading && !loadedOnce" class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            <div v-for="n in 8" :key="n" class="overflow-hidden rounded-xl border bg-card">
                <Skeleton class="aspect-[16/10] w-full rounded-none" />
                <div class="space-y-3 p-4">
                    <Skeleton class="h-4 w-3/4" />
                    <Skeleton class="h-3 w-full" />
                    <Skeleton class="h-3 w-1/2" />
                    <div class="flex justify-between pt-3"><Skeleton class="h-8 w-16" /><Skeleton class="h-8 w-20" /></div>
                </div>
            </div>
        </div>

        <!-- Empty state -->
        <div
            v-else-if="loadedOnce && rows.length === 0"
            class="flex flex-col items-center justify-center gap-2 rounded-xl border border-dashed py-20 text-center"
        >
            <CalendarRangeIcon class="size-10 text-muted-foreground" />
            <p class="text-lg font-medium">No events match your filters</p>
            <p class="text-sm text-muted-foreground">Try widening the date range or clearing the location.</p>
        </div>

        <!-- Virtualized grid: only the visible rows are in the DOM -->
        <div v-else ref="scroller" class="h-[calc(100vh-18rem)] min-h-[440px] overflow-y-auto rounded-xl">
            <div :style="{ height: `${totalHeight}px`, position: 'relative' }">
                <div
                    class="absolute inset-x-0 top-0 grid gap-5"
                    :style="{ transform: `translateY(${offsetY}px)`, gridTemplateColumns: `repeat(${columns}, minmax(0, 1fr))` }"
                >
                    <EventCard
                        v-for="event in visibleItems"
                        :key="event.id"
                        :event="event"
                        class="vfade"
                        data-vcard
                        @registered="event.attendees_count += 1"
                    />
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
@keyframes vfade {
    from {
        opacity: 0;
        transform: translateY(8px);
    }
    to {
        opacity: 1;
        transform: none;
    }
}

.vfade {
    animation: vfade 0.18s ease-out both;
}

@media (prefers-reduced-motion: reduce) {
    .vfade {
        animation: none;
    }
}
</style>
