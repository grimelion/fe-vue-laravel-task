<script setup lang="ts">
import { RotateCcwIcon, SearchIcon } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { EventFilterState } from '@/types/events';

defineProps<{ statuses?: string[] }>();
const filters = defineModel<EventFilterState>('filters', { required: true });
const emit = defineEmits<{ apply: []; reset: [] }>();
</script>

<template>
    <form
        class="flex flex-wrap items-end gap-3 rounded-xl border bg-card p-4 shadow-sm"
        @submit.prevent="emit('apply')"
    >
        <div class="flex flex-col gap-1.5">
            <Label for="f-location">Location</Label>
            <Input
                id="f-location"
                v-model="filters.location"
                placeholder="City or country"
                class="w-48"
            />
        </div>

        <div class="flex flex-col gap-1.5">
            <Label for="f-from">From</Label>
            <Input
                id="f-from"
                v-model="filters.from"
                type="date"
                class="w-40"
            />
        </div>

        <div class="flex flex-col gap-1.5">
            <Label for="f-to">To</Label>
            <Input id="f-to" v-model="filters.to" type="date" class="w-40" />
        </div>

        <div v-if="statuses?.length" class="flex flex-col gap-1.5">
            <Label for="f-status">Status</Label>
            <select
                id="f-status"
                v-model="filters.status"
                class="h-9 rounded-md border border-input bg-background px-3 text-sm capitalize shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
            >
                <option value="">All statuses</option>
                <option
                    v-for="status in statuses"
                    :key="status"
                    :value="status"
                >
                    {{ status.replace('_', ' ') }}
                </option>
            </select>
        </div>

        <div class="flex items-center gap-2">
            <Button type="submit">
                <SearchIcon class="size-4" />
                Apply
            </Button>
            <Button type="button" variant="outline" @click="emit('reset')">
                <RotateCcwIcon class="size-4" />
                Reset
            </Button>
        </div>
    </form>
</template>
