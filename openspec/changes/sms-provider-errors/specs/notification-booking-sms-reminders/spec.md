## MODIFIED Requirements

### Requirement: REQ-SMS-018: Provider API error handling

#### Scenario: Handle provider unavailability gracefully

- **GIVEN** an active channel whose provider throws on send
- **WHEN** the reminder job runs with two due appointments
- **THEN** both appointments are recorded as `failed` with the reason, the run reports them, and the channel stays active

#### Scenario: A failed reminder is tried again

- **GIVEN** an appointment recorded as `failed` that is still inside the channel's window
- **WHEN** the job runs and the provider answers
- **THEN** the reminder is sent, up to the channel's retry count, and recorded as `sent`
