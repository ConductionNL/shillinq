# Tasks: leges-at-intake

<!-- HYDRA CAP: max 20 unindented `- [ ]` lines. This file uses 7. -->

## 1. Schema and admin

- [x] 1.1 Add `feeSchedule` to a register fragment `lib/Settings/register.d/leges-at-intake.json` with the D1 properties and the validity uniqueness (REQ-SOPR-006)
- [x] 1.2 Add the fee schedule settings page with the BbvTaakveld column (D4). Page built 9 Oct 2026 (Government > Fee schedules, `src/manifest.d/fee-schedules.json`). Column built per Q-shillinq-2 (answered 9 Oct): optional `Account.taskField` (`lib/Settings/register.d/public-sector-account-task-field.json`), copied onto `FeeSchedule.revenueTaskField` on save by `FeeScheduleValidationListener` via `lib/Service/RevenueTaskFieldLookup.php`; IV3 reads the same field. Tests: `tests/Unit/Listener/FeeScheduleValidationListenerTest.php`, `tests/Unit/Reporting/Generator/Iv3ReportGeneratorTaskFieldTest.php` (REQ-SOPR-011).

## 2. Journey step

- [x] 2.1 Decide the step: resolve the schedule, append one `leges` request, gate on `payAtIntake`, reuse a resumed run's request (REQ-SOPR-007). This is `LegesIntakeStepService`, covered by PHPUnit
- [ ] 2.2 Amend ADR-085 to name a `payment` step kind, then register the decision as that step's renderer for provider `shillinq` in portaliq. Blocked and not startable; the dependency is recorded in portaliq#617 and the reason is below
  - ADR half written (7 Dec 2026): Ruben accepted the amendment (FINISH-ORDER DECISIONS, 2026-12-07T08:34:58Z); hydra#823 adds Decision 8, a `payment` step kind with `provider`, a `subject` written by an earlier step, and a `required`/`optional` gate, matching this service's outcomes. Renderer half still open, on two links checked today: nextcloud-vue development's `CnJourney` now exists but renders only `form` and `review` steps and writes at the final submit, so it has no `payment` kind and no mid-journey write to raise against; and portaliq development mounts no `CnJourney` (its intake is `lib/Service/Intake/*`). Next: a `payment` kind in `CnJourney` per ADR-085 Decision 8, then portaliq mounts the journey and registers shillinq's renderer.
  - Runtime half built (7 Dec 2026, helper-learniq-2): nextcloud-vue#3211 (merged into nc-vue development 6bc732b4, change `journey-payment-step`) adds the `payment` step kind to `CnJourney`: a step `{ type: 'payment', provider: 'shillinq', subject: '<as of an earlier write>', gate }`, refused at author time without an earlier-written subject or with an amount of its own; `registerJourneyPaymentRenderer('shillinq', Component)` registers this app's renderer, which receives `step`, `subject` (the written object from `committed.objects`), `runId` and `previous` (`{ outcome, requestId }`, for resume) and emits `outcome` with `{ outcome, requestId }` in this service's vocabulary (`noFee`, `complete`, `blocked`, `unpriced`); `required` holds on `blocked`. Still open: shillinq's renderer and the route it calls into `LegesIntakeStepService::evaluate` for the subject (who may call it for an anonymous or DigiD applicant is part of that work), and portaliq mounting `CnJourney` (portaliq#617). Picks up the nc-vue `-dev` build that holds #3211.
  - Shillinq half built (7 Dec 2026, b-shillinq): `POST /api/journey/payment-step` (`JourneyPaymentStepController::evaluate`) reads the subject through OpenRegister as the caller (no read, no fee: 404, nothing raised), resolves the fee from the object as the desk does (`LegesIntakeStepService::evaluateForObject`) and answers `{ outcome, requestId, reason, request, payAtIntake }`. Who may call it: a signed-in user who can read the subject (the conservative choice; an anonymous applicant needs the portal's subject assertion, which goes with portaliq mounting the journey). Renderer `src/journey/ShillinqLegesPaymentStep.vue`, registered for provider `shillinq` by `src/journey/registerLegesPaymentStep.js` from `src/main.js`. Tests: `JourneyPaymentStepControllerTest`, `LegesIntakeStepServiceTest` (object path), vitest `legesPaymentStep.spec.js`. Still open: (1) nextcloud-vue keeps payment renderers in a module-level map and `CnJourney` renders them as a component of its own Vue copy, so a renderer registered by shillinq's bundle reaches only a journey in that bundle; a journey mounted by portaliq needs a cross-bundle registry with a host-agnostic mount pair, as integration leaves have (ADR-019); (2) portaliq mounts `CnJourney` with a `payment` step (portaliq#617).
  - Run store aligned (7 Dec 2026, helper-shillinq-2): nextcloud-vue#3230 (merged into nc-vue development 1ca6ec8, change `journey-run-store-openregister-api`) makes `createJourneyRunStore` speak OpenRegister main's served journey-run API (`/api/journeys/{journeyId}/runs/answer|save|resume`) instead of the never-served `/api/journey-runs`; a writing step's `committed.objects` reach `state.written`, so a payment step after it has its subject. The renderer registry is already cross-bundle (page global, `{ mount, unmount }` pair, nc-vue journey-payment-step task 7). Still open: portaliq mounts `CnJourney` with a `payment` step and, per the 10:36Z decision (b), bundles the renderer and proxies to shillinq's `POST /api/journey/payment-step` through its forward assertion (portaliq#617); picks up the nc-vue `-dev` build that holds #3230.
  - Portal forward built (7 Dec 2026, live-p1; portaliq change `leges-step-in-the-portal-journey` task 3): for the `citizen` and `business` audiences shillinq contributes no collections and no pages, only the endpoint row action `journeyPaymentStep`, attached to dossiq's `case` collection (`attachTo`, portaliq REQ-WJE-004). Portaliq proves the case under the resident's own scope and forwards the case id as `objectId` with `X-Portal-Subject` to `POST /api/portal/journey/payment-step/dossiq/case` (`PortalJourneyPaymentStepController`): 401 without a valid assertion, 403 for another audience, 404 unless the case's `portalSubject` is the asserted subject (checked again here), then `LegesIntakeStepService::evaluateForObject` with RBAC and multitenancy off (no Nextcloud user; the assertion is the credential, as the portal `pay` action), where a fee schedule prices only a case of its own organisation. Answers as `JourneyPaymentStepController::evaluate`. Tests: `PortalJourneyPaymentStepControllerTest`, `PortalContributionProviderTest`. The attached action also shows as a button on a case's detail in the portal (it asks nothing; it shows the fee). Still open: portaliq task 4 (a portal page mounts `CnJourney` with the run API through a portal-session proxy) and the live run of a written application, its leges step and the `required` hold.

### Why `LegesIntakeStepService` has no caller

The class is dark on purpose, and this is the reason rather than an oversight.
It decides a journey step of kind `payment`, and there is no journey to put
a step in. Four links are missing, each checked rather than inferred from the
one before it:

- `CnJourney`, which ADR-085 puts in `@conduction/nextcloud-vue`, was not in
  the library. Zero hits in its source and zero in the built 3.2.0 bundle.
  (7 Dec 2026: it is in nc-vue development now, with `form` and `review`
  steps only.)
- A `journey` and a `journeyRun` are OpenRegister objects (ADR-085). Neither
  is among the 31 schemas in portaliq's register.
- ADR-085 names three step kinds: `form`, `review` and `confirmation`. There
  is no `payment` kind to register a renderer for, and adding one is an
  amendment to that ADR, which task 2.2 now asks for. Shillinq is the driver.
  (7 Dec 2026: amendment accepted, hydra#823.)
- Portaliq's portal still boots React, so its own in-page journey task has
  not landed either. Every task in hydra's `portaliq-phase-two`, which builds
  the journey primitive, is unchecked.

Portaliq's existing intake cannot stand in. Its submit route answers with a
reference and `state: queued` and the citizen leaves; the case object is
written later by a case app. So there is no object to raise a request against
at that moment, and `payAtIntake: required` exists to hold the applicant until
the money is authorized, which a fire-and-forget queue has nobody left to do.
Wiring the service there would give the gate nothing to gate.

So task 2.1's original wording was wrong twice. It claimed the renderer was
registered through the shared portal runtime, and nothing registers anything;
and it said the portaliq renderer was waiting on task 2.2, when task 2.2 is
itself waiting on an ADR amendment and a runtime nobody has built.

## 3. Desk

- [x] 3.1 Return `fee` from `list` on a type object and add "Raise leges request" to the panel (REQ-SOPR-008)
  - Corrected 29 Nov 2026: only the route and the `fee` key had been built. The button was not in the panel, and OpenRegister's integration route dropped `fee` (and the financial documents leaf's `acts`) because neither leaf declared its extra keys (`DeclaresListExtraKeys`); the fee lookup also kept only array rows and never found the host object. Now: both leaves declare their keys, `HostObjectFee` reads the object through `ObjectIdentifier`, and "Raise leges request (€ amount)" is in the payment requests panel and in the financial documents panel (the one a case page mounts, `raise-leges` act on the `payment.request` grant, not offered while a leges request is outstanding). Tests: `HostObjectFeeTest`, `FinancialDocumentLeafProviderTest`, `PaymentRequestLeafProviderTest`, vitest `paymentRequestsPanelRaiseLeges.spec.js` and `financialDocumentsPanelRaiseLeges.spec.js`.

## 4. Quality

- [x] 4.1 PHPUnit: schedule validity, product amount read, step gating per `payAtIntake`, `noFee`, resumed run reuse; run inside the container
- [x] 4.2 Extend `tests/e2e/payment-request-panel.spec.ts` with the desk case; Dutch and English strings; docs with screenshots; tell dossiq which case types to give a `payment` step
  - Desk case built and run live (26 Nov 2026, sandbox Nextcloud 34.0.6 + PostgreSQL 16 + OpenRegister main 01e805cd with openregister#11350): `payment-request-panel.spec.ts` 4 passed. The new test makes its own case type (register + schema with `caseType`), publishes a EUR 125.50 schedule for `bouwvergunning`, raises leges on a case through `POST /api/payment-requests/leges` and finds one `pending` leges request of the schedule's amount on the case, described with its regulation (REQ-SOPR-008). Writing it found three live faults, fixed here except the first: (1) OpenRegister's object API dropped a FeeSchedule's own `register`/`schema` fields, so no schedule could be saved through the settings page (openregister#11350, which supersedes #11192: the body is read raw, as `$request->post` answers the merged parameters in which the route wins); (2) `FeeScheduleService` filtered on `register`, which OpenRegister reads as its own register metadata, and kept only array rows while OpenRegister answers `ObjectEntity` rows, so no fee ever resolved (`FeeScheduleServiceTest::testAFeeResolvesFromEntityRowsWithoutARegisterFilter`, red without the fix); (3) raising leges on a register the instance does not have answered 500, now "No such object." 404 (`PaymentRequestActionControllerTest::testRaisingLegesOnAnAbsentRegisterIsNoSuchObject`). The test skips with the reason while OpenRegister lacks openregister#11350. Left: the panel click and docs screenshots on a dossiq case page (needs dossiq), and telling dossiq which case types get a `payment` step.
  - Done live (29 Nov 2026, sandbox Nextcloud 34 + PostgreSQL 16 + OpenRegister main b8eacc54 + dossiq development 89f13baf): `payment-request-panel.spec.ts` 5 passed. The new test opens a dossiq case of a seeded case type with a published EUR 125.50 schedule, clicks "Raise leges request (€ 125,50)", sees the outstanding payment request on the case, finds the action gone, and reads one `pending` leges request of 125.5 on the case. Strings in en and nl; `docs/user-guide/bookkeeping/payment-requests-on-a-case.md` has the desk section with two screenshots (`-04`, `-05`). Dossiq's case placement allows the act in its full layout (dossiq PR linked from the shillinq PR); its simple layout's Linked card offers it already. Told dossiq (builders-idle.md, 29 Nov): every case type that has a published fee schedule gets the `payment` step, with `payAtIntake` deciding whether it holds the applicant; the step kind itself waits on task 2.2.
