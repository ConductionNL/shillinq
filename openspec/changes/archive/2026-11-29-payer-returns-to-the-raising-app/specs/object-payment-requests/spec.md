# Delta: object-payment-requests

## ADDED Requirements

### Requirement: An app reads the requests on its own object as the system (REQ-SOPR-012)

The payment leaf SHALL offer `listAsApp(appId, register, schema, objectId)` for an enabled app granted `payment.request` in `paymentActionApps`. It is the same grant `createAsApp` writes under (REQ-SOPR-010). It SHALL answer the same envelope as `list()`, with only that object's requests, read without the caller's rights and without the organisation filter, because there may be no user. Examples: the case app answering a resident's portal right after payment, or its job projecting the state under a service account. Any other app SHALL be refused with a 403 and nothing SHALL be read. Like `createAsApp`, the method SHALL NOT be reachable over OpenRegister's HTTP route: the app id comes from PHP in the calling app.

#### Scenario: The case app reads a captured fee with nobody signed in

- **GIVEN** dossiq is granted `payment.request` and a captured leges request stands on case `zaak-7`, written as the system
- **WHEN** dossiq calls `listAsApp('dossiq', 'dossiq', 'Zaak', 'zaak-7')` with no user
- **THEN** the answer lists that request with its state, and no request of another case

#### Scenario: An app without the grant reads nothing

- **GIVEN** larpinq is not granted `payment.request`
- **WHEN** larpinq calls `listAsApp`
- **THEN** it is refused with a 403 and nothing is read
