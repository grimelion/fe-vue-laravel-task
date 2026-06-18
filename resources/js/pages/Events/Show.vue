<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeftIcon, CalendarIcon, MapPinIcon, TicketIcon, UsersIcon } from '@lucide/vue';
import { computed, ref } from 'vue';
import EventImage from '@/components/events/EventImage.vue';
import RegisterDialog from '@/components/events/RegisterDialog.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { eventStatusVariant, formatEventDate, formatPrice } from '@/lib/formatEvent';
import type { EventRow } from '@/types/events';

const props = defineProps<{ event: EventRow }>();

const registerOpen = ref(false);
const goingCount = ref(props.event.attendees_count);

const metaDescription = computed(() => {
    const base = props.event.description || `${props.event.name} — ${props.event.location}`;

    return base.length > 160 ? `${base.slice(0, 157)}…` : base;
});
</script>

<template>
    <Head :title="event.name">
        <meta name="description" :content="metaDescription" />
    </Head>

    <article class="mx-auto flex w-full max-w-4xl flex-col gap-6 p-4 sm:p-6">
        <Link
            href="/events"
            class="inline-flex items-center gap-1.5 text-sm text-muted-foreground transition-colors hover:text-foreground"
        >
            <ArrowLeftIcon class="size-4" />
            Back to events
        </Link>

        <EventImage :images="event.images" :alt="`${event.name} event image`" class="aspect-[21/9] w-full rounded-2xl border" />

        <div class="flex flex-col gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <Badge :variant="eventStatusVariant(event.status)" class="capitalize">{{ event.status.replace('_', ' ') }}</Badge>
                <span class="text-sm capitalize text-muted-foreground">{{ event.type }}</span>
            </div>
            <h1 class="text-3xl font-bold">{{ event.name }}</h1>
        </div>

        <dl class="grid gap-4 rounded-xl border bg-card p-4 sm:grid-cols-2">
            <div class="flex items-start gap-2.5">
                <CalendarIcon class="mt-0.5 size-5 shrink-0 text-muted-foreground" />
                <div>
                    <dt class="text-xs font-medium text-muted-foreground">When</dt>
                    <dd class="text-sm">{{ formatEventDate(event.starts_at, event.timezone) }}</dd>
                </div>
            </div>
            <div class="flex items-start gap-2.5">
                <MapPinIcon class="mt-0.5 size-5 shrink-0 text-muted-foreground" />
                <div>
                    <dt class="text-xs font-medium text-muted-foreground">Where</dt>
                    <dd class="text-sm">{{ event.location }}<template v-if="event.venue"> · {{ event.venue }}</template></dd>
                </div>
            </div>
            <div class="flex items-start gap-2.5">
                <TicketIcon class="mt-0.5 size-5 shrink-0 text-muted-foreground" />
                <div>
                    <dt class="text-xs font-medium text-muted-foreground">Price</dt>
                    <dd class="text-sm">{{ formatPrice(event.min_price) || '—' }}</dd>
                </div>
            </div>
            <div class="flex items-start gap-2.5">
                <UsersIcon class="mt-0.5 size-5 shrink-0 text-muted-foreground" />
                <div>
                    <dt class="text-xs font-medium text-muted-foreground">Attending</dt>
                    <dd class="text-sm">{{ goingCount }} going</dd>
                </div>
            </div>
        </dl>

        <section class="space-y-2">
            <h2 class="text-lg font-semibold">About this event</h2>
            <p class="leading-relaxed text-muted-foreground">{{ event.description }}</p>
        </section>

        <div>
            <Button size="lg" @click="registerOpen = true">Register interest</Button>
        </div>
    </article>

    <RegisterDialog v-model:open="registerOpen" :event="event" @registered="goingCount += 1" />
</template>
