# Tasks: platform-help-agent

<!-- HYDRA CAP: max 20 unindented `- [ ]` lines. This file uses 7. -->

## 1. Hermiq contract

- [x] 1.1 Read hermiq's `AgentTemplateService` import path and package format (development) and record whether another app can offer a package; choose the listener or the admin-notification route accordingly (REQ-PHA-002). Verify: file and line in the PR body.

## 2. Articles

- [x] 2.1 Add the `HelpArticle` schema fragment (REQ-PHA-001). Verify: `npm run check:registers`.
- [x] 2.2 Repair step seeding articles from `docs/` with page ids from manifest `documentationUrl`s and hash-based skipping (REQ-PHA-001). Verify: PHPUnit for new, changed and unchanged files.
- [x] 2.3 Help articles index under Documentation (design D3). Verify: `npm run check:manifest`.

## 3. Agent

- [x] 3.1 The `shillinq-helper` template file and its offer to hermiq (REQ-PHA-002, REQ-PHA-003). Verify: PHPUnit that the package carries no secret and restricts `views` to `HelpArticle`.
- [x] 3.2 Live check on an instance with hermiq: instantiate the helper and ask the period close question (REQ-PHA-003). Verify: the answer and its link in the PR body.
  - Partly written (24 Nov 2026) in `tests/e2e/platform-help-agent.spec.ts`: the period close HelpArticle and its index (REQ-PHA-001), and, once the helper exists in hermiq, the question through hermiq's chat with the article link in the answer (REQ-PHA-003). Left: instantiating the template (REQ-PHA-002) has no hermiq route this repo names, so the ask test skips until an administrator instantiated it; the period close pages now declare the guide as `documentationUrl` (24 Nov 2026), so the article gets both as `pageIds` (design D1).
  - DONE 6 Dec 2026 (live-7, sandbox Nextcloud 34.0.6 + PostgreSQL 16, OpenRegister main, hermiq and shillinq development, hermiq on a local Qwen2.5-7B-Instruct through its openai-compatible provider): hermiq collected shillinq's offer quarantined (scan clean), the administrator approved it and made the agent (`collect-from-apps`, `approve`, `instantiate`; spec step 2 now does this). Asked 'hoe sluit ik september af?' with the PeriodCloseDetail context, the helper searched HelpArticle by page id, found 'Close a fiscal period' and ended with https://shillinq.conduction.nl/user-guide/user/period-close; `platform-help-agent.spec.ts` steps 2 and 3 passed. Found live and fixed: the seeder read only src/manifest.json, so the article had no pageIds once the period close pages moved into src/manifest.d. Left: the small model answered in English to a Dutch question; the prompt already asks for the user's language.
- [x] 3.3 Dutch and English strings for the template's description and the articles index. Verify: `npm run test:l10n`, `npm run test:l10n-parity`.

Quality reminders (not tracked as tasks): `composer check:strict` once before push.
