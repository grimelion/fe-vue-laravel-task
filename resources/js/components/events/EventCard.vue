<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { CalendarIcon, MapPinIcon, UsersIcon } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { eventStatusVariant, formatDateBadge, formatEventDate, formatPrice } from '@/lib/formatEvent';
import type { EventRow } from '@/types/events';
import EventImage from './EventImage.vue';
import RegisterDialog from './RegisterDialog.vue';

const props = defineProps<{ event: EventRow }>();
defineEmits<{ registered: [] }>();

const registerOpen = ref(false);
const dateBadge = computed(() => formatDateBadge(props.event.starts_at, props.event.timezone));
</script>

<template>
    <article
        class="group flex flex-col overflow-hidden rounded-xl border bg-card text-card-foreground shadow-sm transition-all duration-300 hover:-translate-y-1 hover:shadow-lg"
    >
        <div class="relative">
            <EventImage :images="event.images" :alt="`${event.name} event image`" class="aspect-[16/10] w-full" />

            <div class="absolute left-3 top-3 flex flex-col items-center rounded-lg bg-background/90 px-2.5 py-1 text-center shadow-sm backdrop-blur">
                <span class="text-[10px] font-semibold tracking-wide text-muted-foreground">{{ dateBadge.month }}</span>
                <span class="text-lg font-bold leading-none">{{ dateBadge.day }}</span>
            </div>

            <Badge :variant="eventStatusVariant(event.status)" class="absolute right-3 top-3 capitalize">
                {{ event.status.replace('_', ' ') }}
            </Badge>
        </div>

        <div class="flex flex-1 flex-col gap-3 p-4">
            <div class="space-y-1">
                <h3 class="text-base font-semibold">
                    <Link :href="`/events/${event.id}`" class="line-clamp-1 hover:underline">{{ event.name }}</Link>
                </h3>
                <p class="line-clamp-2 min-h-[2.5rem] text-sm text-muted-foreground">{{ event.description }}</p>
            </div>

            <div class="mt-auto space-y-1.5 text-sm text-muted-foreground">
                <p class="flex items-center gap-1.5">
                    <MapPinIcon class="size-3.5 shrink-0" />
                    <span class="line-clamp-1">{{ event.location }}</span>
                </p>
                <p class="flex items-center gap-1.5">
                    <CalendarIcon class="size-3.5 shrink-0" />
                    <span class="line-clamp-1">{{ formatEventDate(event.starts_at, event.timezone) }}</span>
                </p>
            </div>

            <div class="flex items-center justify-between border-t pt-3">
                <div class="flex flex-col">
                    <span class="font-semibold text-foreground">{{ formatPrice(event.min_price) || '—' }}</span>
                    <span class="flex items-center gap-1 text-xs text-muted-foreground">
                        <UsersIcon class="size-3" /> {{ event.attendees_count }} going
                    </span>
                </div>
                <Button size="sm" @click="registerOpen = true">Register</Button>
            </div>
        </div>

        <RegisterDialog v-model:open="registerOpen" :event="event" @registered="$emit('registered')" />
    </article>
</template>
