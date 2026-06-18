import { computed, onBeforeUnmount, ref, watch  } from 'vue';
import type {Ref} from 'vue';

interface VirtualGridOptions {
    /** Gap between rows/columns in px (matches the grid's `gap`). */
    gap?: number;
    /** Extra rows rendered above/below the viewport. */
    overscanRows?: number;
    /** Initial row-height guess before a real card is measured. */
    estimateRowHeight?: number;
    /** Distance from the bottom (px) at which to request more items. */
    endThreshold?: number;
    /** Called when the user scrolls near the end (for infinite loading). */
    onReachEnd?: () => void;
}

/**
 * Windowing for a responsive card grid inside a fixed-height scroll container.
 *
 * Only the visible rows (+ overscan) are rendered, so the DOM stays small no
 * matter how many items are loaded. Column count is derived from the
 * container's width (not the viewport) so it stays correct under the sidebar.
 */
export function useVirtualGrid<T>(
    scroller: Ref<HTMLElement | null>,
    items: Ref<T[]>,
    options: VirtualGridOptions = {},
) {
    const gap = options.gap ?? 20;
    const overscanRows = options.overscanRows ?? 3;
    const endThreshold = options.endThreshold ?? 800;

    const columns = ref(1);
    const rowHeight = ref(options.estimateRowHeight ?? 360);
    const scrollTop = ref(0);
    const viewportHeight = ref(0);

    let frame = 0;
    let detach: () => void = () => {};

    function columnsForWidth(width: number): number {
        if (width >= 1280) {
            return 4;
        }

        if (width >= 1024) {
            return 3;
        }

        if (width >= 640) {
            return 2;
        }

        return 1;
    }

    function measure(): void {
        const el = scroller.value;

        if (! el) {
            return;
        }

        viewportHeight.value = el.clientHeight;
        columns.value = columnsForWidth(el.clientWidth);
        const card = el.querySelector<HTMLElement>('[data-vcard]');

        if (card) {
            rowHeight.value = card.offsetHeight + gap;
        }
    }

    function onScroll(): void {
        if (frame) {
            return;
        }

        frame = requestAnimationFrame(() => {
            frame = 0;
            const el = scroller.value;

            if (! el) {
                return;
            }

            scrollTop.value = el.scrollTop;

            if (options.onReachEnd && el.scrollTop + el.clientHeight >= el.scrollHeight - endThreshold) {
                options.onReachEnd();
            }
        });
    }

    // Attach whenever the scroll element appears/changes (it mounts after the
    // initial loading state, not on first render).
    watch(scroller, (el) => {
        detach();

        if (! el) {
            return;
        }

        el.addEventListener('scroll', onScroll, { passive: true });
        const resizeObserver = new ResizeObserver(() => measure());
        resizeObserver.observe(el);
        measure();
        detach = () => {
            el.removeEventListener('scroll', onScroll);
            resizeObserver.disconnect();
        };
    }, { immediate: true });

    onBeforeUnmount(() => {
        detach();

        if (frame) {
            cancelAnimationFrame(frame);
        }
    });

    const totalRows = computed(() => Math.ceil(items.value.length / columns.value));
    const totalHeight = computed(() => totalRows.value * rowHeight.value);

    const startRow = computed(() => Math.max(0, Math.floor(scrollTop.value / rowHeight.value) - overscanRows));
    const endRow = computed(() => {
        const visibleRows = Math.ceil(viewportHeight.value / rowHeight.value) + overscanRows * 2;

        return Math.min(totalRows.value, startRow.value + visibleRows);
    });

    const offsetY = computed(() => startRow.value * rowHeight.value);
    const visibleItems = computed(() => items.value.slice(startRow.value * columns.value, endRow.value * columns.value));

    function scrollToTop(): void {
        scroller.value?.scrollTo({ top: 0 });
        scrollTop.value = 0;
    }

    return { columns, totalHeight, offsetY, visibleItems, measure, scrollToTop };
}
