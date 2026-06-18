<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { EventRow } from '@/types/events';

const open = defineModel<boolean>('open', { default: false });
const props = defineProps<{ event: Pick<EventRow, 'id' | 'name'> }>();
const emit = defineEmits<{ registered: [] }>();

const form = useForm({ name: '', email: '' });

function submit(): void {
    form.post(`/events/${props.event.id}/attendees`, {
        preserveScroll: true,
        onSuccess: () => {
            toast.success(`You're on the list for ${props.event.name}!`, {
                description: 'Check your email for a confirmation.',
            });
            form.reset();
            open.value = false;
            emit('registered');
        },
    });
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Register for {{ event.name }}</DialogTitle>
                <DialogDescription>
                    Add your details and we'll email you a confirmation.
                </DialogDescription>
            </DialogHeader>

            <form class="space-y-4" @submit.prevent="submit">
                <div class="grid gap-2">
                    <Label for="reg-name">Name</Label>
                    <Input
                        id="reg-name"
                        v-model="form.name"
                        required
                        placeholder="Your name"
                        autocomplete="name"
                    />
                    <InputError :message="form.errors.name" />
                </div>

                <div class="grid gap-2">
                    <Label for="reg-email">Email</Label>
                    <Input
                        id="reg-email"
                        v-model="form.email"
                        type="email"
                        required
                        placeholder="you@example.com"
                        autocomplete="email"
                    />
                    <InputError :message="form.errors.email" />
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="open = false"
                        >Cancel</Button
                    >
                    <Button type="submit" :disabled="form.processing">
                        {{ form.processing ? 'Registering…' : 'Register' }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
