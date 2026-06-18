export interface EventRow {
    id: string;
    type: string;
    status: string;
    latitude: number;
    longitude: number;
    name: string;
    description: string;
    venue: string | null;
    min_price: number | null;
    starts_at: string | null; // ISO-8601 (UTC)
    ends_at: string | null;
    timezone: string; // IANA, event-local
    location: string;
    images: string[];
    attendees_count: number;
}

export interface EventMarker {
    id: string;
    lat: number;
    lng: number;
    name: string;
    description: string;
    status: string;
    starts_at: string | null;
    timezone: string;
    location: string;
    image: string | null;
}

export interface EventFilterState {
    status: string;
    from: string;
    to: string;
    location: string;
}

export interface EventListStats {
    ms: number;
    bytes: number;
}

export interface EventDataResponse {
    data: EventRow[];
    current_page: number;
    last_page: number;
    total: number;
    stats: EventListStats;
}

export interface EventCluster {
    lat: number;
    lng: number;
    count: number;
}

export interface EventMapResponse {
    mode: 'markers' | 'clusters';
    total: number;
    markers?: EventMarker[];
    clusters?: EventCluster[];
}
