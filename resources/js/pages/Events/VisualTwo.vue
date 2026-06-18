<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { CalendarIcon, LayoutGridIcon, Loader2Icon, MapPinIcon, XIcon } from '@lucide/vue';
import L from 'leaflet';
import 'leaflet.markercluster';
import 'leaflet/dist/leaflet.css';
import 'leaflet.markercluster/dist/MarkerCluster.css';
import 'leaflet.markercluster/dist/MarkerCluster.Default.css';
import { onBeforeUnmount, onMounted, reactive, ref, shallowRef } from 'vue';
import EventFilters from '@/components/events/EventFilters.vue';
import RegisterDialog from '@/components/events/RegisterDialog.vue';
import { Button } from '@/components/ui/button';
import { formatEventDate } from '@/lib/formatEvent';
import type { EventCluster, EventFilterState, EventMapResponse, EventMarker } from '@/types/events';

const statuses = ['draft', 'published', 'cancelled', 'sold_out'];
const filters = reactive<EventFilterState>({ status: '', from: '', to: '', location: '' });

const mapEl = ref<HTMLElement | null>(null);
let map: L.Map | null = null;
let markerGroup: L.MarkerClusterGroup | null = null;
let clusterLayer: L.LayerGroup | null = null;
let debounce: number | undefined;

const total = ref(0);
const aggregated = ref(false);
const loading = ref(false);
const selected = shallowRef<EventMarker | null>(null);
const registerOpen = ref(false);

const PIN_COLORS: Record<string, string> = {
    published: '#6366f1',
    cancelled: '#ef4444',
    sold_out: '#a855f7',
    draft: '#9ca3af',
};

function markerIcon(status: string): L.DivIcon {
    return L.divIcon({
        className: 'event-pin',
        html: `<span style="--pin:${PIN_COLORS[status] ?? '#6366f1'}"></span>`,
        iconSize: [18, 18],
        iconAnchor: [9, 9],
    });
}

function clusterIcon(count: number): L.DivIcon {
    const size = count >= 1000 ? 56 : count >= 100 ? 48 : 40;
    const label = count >= 1000 ? `${Math.round(count / 100) / 10}k` : String(count);

    return L.divIcon({
        className: 'event-cluster',
        html: `<span style="width:${size}px;height:${size}px">${label}</span>`,
        iconSize: [size, size],
        iconAnchor: [size / 2, size / 2],
    });
}

function renderMarkers(markers: EventMarker[]): void {
    if (!markerGroup) {
        return;
    }

    markerGroup.addLayers(
        markers.map((m) => {
            const marker = L.marker([m.lat, m.lng], { icon: markerIcon(m.status) });
            marker.on('click', () => (selected.value = m));

            return marker;
        }),
    );
}

function renderClusters(clusters: EventCluster[]): void {
    if (!clusterLayer) {
        return;
    }

    for (const c of clusters) {
        const marker = L.marker([c.lat, c.lng], { icon: clusterIcon(c.count) });
        marker.on('click', () => {
            if (!map) {
                return;
            }

            map.flyTo([c.lat, c.lng], Math.min(map.getZoom() + 3, 12), { duration: 0.6 });
        });
        clusterLayer.addLayer(marker);
    }
}

async function fetchMap(): Promise<void> {
    if (!map) {
        return;
    }

    loading.value = true;

    const b = map.getBounds();
    const params = new URLSearchParams({
        n: String(b.getNorth()),
        s: String(b.getSouth()),
        e: String(b.getEast()),
        w: String(b.getWest()),
        zoom: String(map.getZoom()),
    });

    if (filters.status) {
        params.set('status', filters.status);
    }

    if (filters.from) {
        params.set('from', filters.from);
    }

    if (filters.to) {
        params.set('to', filters.to);
    }

    if (filters.location) {
        params.set('location', filters.location);
    }

    try {
        const res = await fetch(`/events/map-data?${params.toString()}`, { headers: { Accept: 'application/json' } });
        const data: EventMapResponse = await res.json();
        total.value = data.total;
        aggregated.value = data.mode === 'clusters';

        markerGroup?.clearLayers();
        clusterLayer?.clearLayers();

        if (data.mode === 'clusters') {
            renderClusters(data.clusters ?? []);
        } else {
            renderMarkers(data.markers ?? []);
        }
    } finally {
        loading.value = false;
    }
}

function debouncedFetch(): void {
    window.clearTimeout(debounce);
    debounce = window.setTimeout(fetchMap, 300);
}

function applyFilters(): void {
    fetchMap();
}

function reset(): void {
    filters.status = '';
    filters.from = '';
    filters.to = '';
    filters.location = '';
    fetchMap();
}

onMounted(() => {
    map = L.map(mapEl.value as HTMLElement, { center: [25, 5], zoom: 2, worldCopyJump: true });
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap contributors',
        maxZoom: 19,
    }).addTo(map);

    markerGroup = L.markerClusterGroup({ chunkedLoading: true, showCoverageOnHover: false });
    clusterLayer = L.layerGroup();
    map.addLayer(markerGroup);
    map.addLayer(clusterLayer);
    map.on('moveend', debouncedFetch);

    // Container is sized after layout; make sure Leaflet measures it.
    window.setTimeout(() => map?.invalidateSize(), 0);
    fetchMap();
});

onBeforeUnmount(() => {
    window.clearTimeout(debounce);
    map?.remove();
    map = null;
});
</script>

<template>
    <Head title="Events — Map">
        <meta
            name="description"
            content="Explore events worldwide on an interactive map. Filter by date and location, then register your interest."
        />
    </Head>

    <div class="flex flex-col gap-4 p-4 sm:p-6">
        <section class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold sm:text-3xl">Events map</h1>
                <p class="text-sm text-muted-foreground">
                    Explore events by location — pan and zoom; clusters break apart as you zoom in.
                </p>
            </div>
            <Link
                href="/events-visual-1"
                class="inline-flex items-center gap-2 rounded-lg border bg-card px-4 py-2 text-sm font-medium shadow-sm transition-colors hover:bg-accent"
            >
                <LayoutGridIcon class="size-4" />
                Grid view
            </Link>
        </section>

        <EventFilters :filters="filters" :statuses="statuses" @apply="applyFilters" @reset="reset" />

        <div class="relative h-[70vh] min-h-[500px] overflow-hidden rounded-xl border shadow-sm">
            <div ref="mapEl" class="absolute inset-0 z-0" />

            <div class="pointer-events-none absolute left-3 top-3 z-[1000] flex items-center gap-2 rounded-lg bg-background/90 px-3 py-1.5 text-sm shadow-sm backdrop-blur">
                <Loader2Icon v-if="loading" class="size-4 animate-spin text-muted-foreground" />
                <span v-else class="font-medium">{{ total.toLocaleString() }} events</span>
                <span v-if="aggregated && !loading" class="text-xs text-muted-foreground">· zoom in to open</span>
            </div>

            <Transition
                enter-active-class="transition-transform duration-300 ease-out"
                leave-active-class="transition-transform duration-300 ease-in"
                enter-from-class="translate-x-full"
                leave-to-class="translate-x-full"
            >
                <aside
                    v-if="selected"
                    class="absolute right-0 top-0 z-[1000] flex h-full w-80 max-w-[85%] flex-col border-l bg-card shadow-2xl"
                >
                    <div class="relative">
                        <img :src="selected.image ?? '/images/events/event-01.svg'" :alt="selected.name" class="h-40 w-full object-cover" />
                        <button
                            type="button"
                            aria-label="Close"
                            class="absolute right-2 top-2 grid size-8 place-items-center rounded-full bg-black/50 text-white transition-colors hover:bg-black/70"
                            @click="selected = null"
                        >
                            <XIcon class="size-4" />
                        </button>
                    </div>

                    <div class="flex flex-1 flex-col gap-3 overflow-y-auto p-4">
                        <h2 class="text-lg font-semibold">{{ selected.name }}</h2>
                        <p class="flex items-center gap-1.5 text-sm text-muted-foreground">
                            <MapPinIcon class="size-4 shrink-0" />
                            {{ selected.location }}
                        </p>
                        <p class="flex items-center gap-1.5 text-sm text-muted-foreground">
                            <CalendarIcon class="size-4 shrink-0" />
                            {{ formatEventDate(selected.starts_at, selected.timezone) }}
                        </p>

                        <p v-if="selected.description" class="line-clamp-4 text-sm text-muted-foreground">
                            {{ selected.description }}
                        </p>

                        <div class="mt-auto flex flex-col gap-2 pt-2">
                            <Button @click="registerOpen = true">Register</Button>
                            <Link
                                :href="`/events/${selected.id}`"
                                class="text-center text-sm text-muted-foreground underline-offset-4 hover:underline"
                            >
                                View full details
                            </Link>
                        </div>
                    </div>
                </aside>
            </Transition>
        </div>

        <RegisterDialog v-if="selected" v-model:open="registerOpen" :event="selected" />
    </div>
</template>

<style>
/* Global (not scoped): Leaflet injects marker HTML outside the component scope. */
.event-pin span {
    display: block;
    width: 14px;
    height: 14px;
    border-radius: 9999px;
    background: var(--pin);
    border: 2px solid #fff;
    box-shadow: 0 1px 4px rgb(0 0 0 / 0.4);
}

.event-cluster span {
    display: grid;
    place-items: center;
    border-radius: 9999px;
    background: rgb(99 102 241 / 0.85);
    color: #fff;
    font-size: 13px;
    font-weight: 600;
    border: 2px solid #fff;
    box-shadow: 0 2px 8px rgb(0 0 0 / 0.35);
}
</style>
