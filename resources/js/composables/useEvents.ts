import { computed, reactive, ref } from 'vue';
import type {
    EventDataResponse,
    EventFilterState,
    EventRow,
} from '@/types/events';

/**
 * Shared listing state for the card-grid page: filterable, paginated, with
 * infinite scroll and cumulative load stats. Talks to GET /events/data.
 */
export function useEvents(initial: Partial<EventFilterState> = {}) {
    const filters = reactive<EventFilterState>({
        status: '',
        from: '',
        to: '',
        location: '',
        ...initial,
    });

    const rows = ref<EventRow[]>([]);
    const page = ref(0);
    const lastPage = ref<number | null>(null);
    const total = ref<number | null>(null);
    const loading = ref(false);
    const loadedOnce = ref(false);
    const stats = reactive({ ms: 0, bytes: 0 });

    const hasMore = computed(
        () => lastPage.value === null || page.value < lastPage.value,
    );

    function buildQuery(nextPage: number): string {
        const params = new URLSearchParams({ page: String(nextPage) });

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

        return params.toString();
    }

    async function loadMore(): Promise<void> {
        if (loading.value || !hasMore.value) {
            return;
        }

        loading.value = true;

        try {
            const response = await fetch(
                `/events/data?${buildQuery(page.value + 1)}`,
                {
                    headers: { Accept: 'application/json' },
                },
            );
            const payload: EventDataResponse = await response.json();

            rows.value.push(...payload.data);
            page.value = payload.current_page;
            lastPage.value = payload.last_page;
            total.value = payload.total;
            stats.ms += payload.stats.ms;
            stats.bytes += payload.stats.bytes;
            loadedOnce.value = true;
        } finally {
            loading.value = false;
        }
    }

    function applyFilters(): Promise<void> {
        rows.value = [];
        page.value = 0;
        lastPage.value = null;
        total.value = null;
        stats.ms = 0;
        stats.bytes = 0;
        loadedOnce.value = false;

        return loadMore();
    }

    function reset(): Promise<void> {
        filters.status = '';
        filters.from = '';
        filters.to = '';
        filters.location = '';

        return applyFilters();
    }

    return {
        filters,
        rows,
        total,
        loading,
        loadedOnce,
        stats,
        hasMore,
        loadMore,
        applyFilters,
        reset,
    };
}
