<x-mail::message>
# You're registered, {{ $attendee->name }}! 🎉

Thanks for registering interest in **{{ $event->name }}**. Here are the details:

- **When:** {{ $event->startsAt?->setTimezone($timezone)->format('D, M j, Y · g:i A') }} ({{ $timezone }})
- **Where:** {{ $location }}

<x-mail::button :url="$url">
View event
</x-mail::button>

We'll send you a reminder as the date approaches. See you there!

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
