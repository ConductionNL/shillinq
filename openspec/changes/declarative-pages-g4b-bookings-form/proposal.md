# Proposal: BookingsForm is a manifest form page

## Why

`BookingsForm` (`/bookings/calendar/:calendarId/new`) is a routed `type: "custom"` page, so it does not share the fleet's header, actions and cards. It is converted to a `type: "form"` page over the shared form page (ConductionNL/shillinq#5507, part of ConductionNL/shillinq#5020).

## What changes

- `BookingsForm` becomes a form page with the fields title, attendee, start time, end time and status. A submit handler, `submitBooking`, checks the times, turns them into UTC and posts them to `/api/v2/calendars/:calendarId/bookings`.
- A 409 from that endpoint shows the server's conflict with a Send anyway button (`onConflict: confirm-override`); sending anyway posts the same booking with `overrideConflict: true`.
- The routed `BookingsForm` entry is gone from `src/registry.js`. `src/views/bookings/BookingForm.vue` stays: the calendar page still draws it in its side panel when a free slot is clicked.

## Decision

The form page type has no date-time input, so the start and end times are text fields that read a local time such as `2026-05-21T14:00`. The old form used the browser's date-time picker. A date-time field type in the form page is a follow-up in ConductionNL/nextcloud-vue; until then the page has the text fields and a help line under each.
