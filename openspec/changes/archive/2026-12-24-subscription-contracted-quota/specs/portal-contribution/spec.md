## ADDED Requirements

### Requirement: A subscription states what the customer contracted

A RecurringInvoiceProfile MAY state the seats (`contractedSeats`) and the
storage in bytes (`contractedStorageBytes`) the customer contracted, and the
portal `subscriptions` collection SHALL expose both, so the portal can measure
an environment's users and storage in use against them.

#### Scenario: The portal reads the contracted seats and storage

- GIVEN Gemeente Noorderwaard's active subscription of 420 licences and 2 TB
- WHEN the portal reads the customer's subscriptions
- THEN each row carries contractedSeats 420 and contractedStorageBytes 2000000000000
