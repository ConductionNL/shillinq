# Tasks

- [x] Entry point: the `LeaseTransition` record with a `run` transition from `draft` to `posted` whose action `RunLeaseTransitionAction` calls `LeaseTransitionWizard::compute()`
- [ ] The action posts the opening entries
- [x] Bump the schema and register versions
- [x] Unit tests for both methods through the action
- [x] The create form for the record is manifest configuration over the standard form widget
