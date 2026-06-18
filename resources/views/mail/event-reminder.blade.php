<x-mail::message>
# {{ $window === '24-hour' ? 'Tomorrow' : 'In 3 days' }}: {{ $event->name }}

Hi {{ $attendee->name }}, this is a friendly reminder that **{{ $event->name }}** is coming up.

- **When:** {{ $event->startsAt?->setTimezone($timezone)->format('D, M j, Y · g:i A') }} ({{ $timezone }})
- **Where:** {{ $location }}

<x-mail::button :url="$url">
View event
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
