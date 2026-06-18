<script setup lang="ts">
import { ChevronLeftIcon, ChevronRightIcon } from '@lucide/vue';
import { ref } from 'vue';
import { cn } from '@/lib/utils';

const props = defineProps<{ images: string[]; alt?: string; class?: string }>();

const index = ref(0);

function go(next: number): void {
    const count = props.images.length;
    index.value = (next + count) % count;
}
</script>

<template>
    <div :class="cn('group relative overflow-hidden bg-muted', props.class)">
        <img
            v-for="(image, i) in images"
            :key="image"
            :src="image"
            :alt="alt ?? 'Event image'"
            loading="lazy"
            class="absolute inset-0 h-full w-full object-cover transition-opacity duration-500 ease-out"
            :class="i === index ? 'opacity-100' : 'opacity-0'"
        />

        <template v-if="images.length > 1">
            <button
                type="button"
                aria-label="Previous image"
                class="absolute top-1/2 left-2 grid size-7 -translate-y-1/2 place-items-center rounded-full bg-black/40 text-white opacity-0 transition-opacity duration-200 group-hover:opacity-100 hover:bg-black/60 focus-visible:opacity-100"
                @click.stop.prevent="go(index - 1)"
            >
                <ChevronLeftIcon class="size-4" />
            </button>
            <button
                type="button"
                aria-label="Next image"
                class="absolute top-1/2 right-2 grid size-7 -translate-y-1/2 place-items-center rounded-full bg-black/40 text-white opacity-0 transition-opacity duration-200 group-hover:opacity-100 hover:bg-black/60 focus-visible:opacity-100"
                @click.stop.prevent="go(index + 1)"
            >
                <ChevronRightIcon class="size-4" />
            </button>

            <div
                class="absolute bottom-2 left-1/2 flex -translate-x-1/2 gap-1.5"
            >
                <button
                    v-for="(image, i) in images"
                    :key="`dot-${image}`"
                    type="button"
                    :aria-label="`Go to image ${i + 1}`"
                    class="h-1.5 rounded-full bg-white/60 transition-all duration-200"
                    :class="i === index ? 'w-4 bg-white' : 'w-1.5'"
                    @click.stop.prevent="go(i)"
                />
            </div>
        </template>
    </div>
</template>
