/**
 * Formats event date/time in the event's *local* timezone (derived from its
 * coordinates server-side), so a concert in Tokyo reads in JST regardless of
 * where the viewer is.
 */
export function formatEventDate(iso: string | null, timeZone: string): string {
    if (!iso) {
        return 'Date to be announced';
    }

    try {
        return new Intl.DateTimeFormat(undefined, {
            weekday: 'short',
            month: 'short',
            day: 'numeric',
            year: 'numeric',
            hour: 'numeric',
            minute: '2-digit',
            timeZone,
            timeZoneName: 'short',
        }).format(new Date(iso));
    } catch {
        return new Date(iso).toLocaleString();
    }
}

/** Compact calendar-chip parts (e.g. "NOV" / "14") in the event's timezone. */
export function formatDateBadge(
    iso: string | null,
    timeZone: string,
): { month: string; day: string } {
    if (!iso) {
        return { month: '—', day: '—' };
    }

    const date = new Date(iso);
    const opts = { timeZone } as const;

    return {
        month: new Intl.DateTimeFormat(undefined, { month: 'short', ...opts })
            .format(date)
            .toUpperCase(),
        day: new Intl.DateTimeFormat(undefined, {
            day: 'numeric',
            ...opts,
        }).format(date),
    };
}

/** Short time only, in the event's timezone (e.g. "7:30 PM JST"). */
export function formatEventTime(iso: string | null, timeZone: string): string {
    if (!iso) {
        return '';
    }

    try {
        return new Intl.DateTimeFormat(undefined, {
            hour: 'numeric',
            minute: '2-digit',
            timeZone,
            timeZoneName: 'short',
        }).format(new Date(iso));
    } catch {
        return '';
    }
}

export function formatPrice(value: number | null, currency = 'USD'): string {
    if (value === null) {
        return '';
    }

    if (value <= 0) {
        return 'Free';
    }

    return new Intl.NumberFormat(undefined, {
        style: 'currency',
        currency,
        maximumFractionDigits: 0,
    }).format(value);
}

export type BadgeVariant = 'default' | 'secondary' | 'destructive' | 'outline';

/** Maps an event status to a shadcn Badge variant (shared by card / map / detail). */
export function eventStatusVariant(status: string): BadgeVariant {
    const variants: Record<string, BadgeVariant> = {
        published: 'default',
        cancelled: 'destructive',
        sold_out: 'secondary',
    };

    return variants[status] ?? 'outline';
}
