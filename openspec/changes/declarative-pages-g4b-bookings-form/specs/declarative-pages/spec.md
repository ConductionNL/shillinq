## MODIFIED Requirements

### Requirement: The BookingsForm page is manifest config over the shared form page type

The booking creation page MUST be declared in `src/manifest.d/10-bookings-resource-calendar.json` as a `type: "form"` page with a submit handler, not as a routed custom page.

#### Scenario: The form is a form page

- **GIVEN** the page `BookingsForm` on `/bookings/calendar/:calendarId/new`
- **WHEN** it loads
- **THEN** the manifest declares it as a `form` page with the fields title, attendee, start time, end time and status and the submit handler `submitBooking`, and it is no longer a routed `type: "custom"` page

#### Scenario: A valid booking is created on the calendar of the route

- **GIVEN** a booking of at least 15 minutes
- **WHEN** the user submits the form
- **THEN** the times are sent as UTC, `confirm` is true only for the status Confirmed, and the booking is posted to the calendar the route names

#### Scenario: An invalid booking is not sent

- **GIVEN** an end time at or before the start time, or a duration under 15 minutes
- **WHEN** the user submits the form
- **THEN** nothing is posted and the page shows why

#### Scenario: A conflict can be overridden

- **GIVEN** the bookings endpoint answers 409
- **WHEN** the page shows the conflict and the user chooses Send anyway
- **THEN** the same booking is posted again with `overrideConflict: true`

#### Scenario: The page is still opened by its own route

- **GIVEN** the page has no menu entry
- **WHEN** the user opens `/bookings/calendar/:calendarId/new`
- **THEN** the form renders with the same rights check as before, and the nav reachability baseline still lists the page with its reason
