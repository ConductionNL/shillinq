# Tasks

- [x] Entry point: the move into BBV mode is the declared self-transition `enterBbv` on the administration, with the `LifecycleActionInterface` action `ProposeRgsCodesAction` that calls `RgsAccountMapper` to propose a D-code for each account without `rgsDecentraalCode`, and the `requires` guard `RgsMappingGuard::requireEveryAccountMapped` that refuses to finish while an account has none. No field held BBV mode yet, so the administration gains `bbvCompliance` (the spec's `bbv_compliance`). No controller or background job
- [x] Bump the schema and register versions
- [x] Unit tests: the proposal for every account, and the refusal while one is unmapped
