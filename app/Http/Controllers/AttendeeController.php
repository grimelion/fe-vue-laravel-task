<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAttendeeRequest;
use App\Mail\RegistrationConfirmation;
use App\Models\Event;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Mail;

class AttendeeController extends Controller
{
    public function store(StoreAttendeeRequest $request, Event $event): RedirectResponse
    {
        $attendee = $event->attendees()->create($request->validated());

        Mail::to($attendee->email)->queue(new RegistrationConfirmation($attendee));

        return back()->with('success', "You're on the list for {$event->name} — check your email for confirmation.");
    }
}
