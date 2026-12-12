// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Register shillinq as the provider of `payment` journey steps
// (ADR-085 Decision 8, leges-at-intake 2.2), from the every-page init script.
//
// The journey that asks for leges is mounted by ANOTHER app's bundle
// (portaliq, portaliq#617). nextcloud-vue keeps payment renderers on the page
// global (journey-payment-step task 7, nextcloud-vue#3219), so a registration
// from this script reaches that journey. It registers a mount pair, not a
// component: a shillinq component is compiled against shillinq's own Vue copy
// and renders blank under the host's. The pair roots shillinq's own app at an
// element the journey owns, exactly as the finance leaves do; the renderer
// loads as a chunk of its own, only when a journey reaches the step.
//
// The registration is imported from the library's source module, not its
// barrel, so the every-page bundle stays small.

import { registerJourneyPaymentRenderer } from '@conduction/nextcloud-vue/src/utils/journeyPaymentRenderers.js'
import { mountPairFor } from '../integrations/leafMount.js'

/**
 * The provider id a `payment` step names to reach shillinq.
 *
 * @type {string}
 */
export const LEGES_PAYMENT_PROVIDER = 'shillinq'

/**
 * The mount pair. The journey hands `mount` the props
 * `{ step, subject, runId, previous, onOutcome }`; forwarded to the renderer,
 * `onOutcome` is its listener for the `outcome` event it emits.
 *
 * @type {{mount: (el: Element, props: object) => void, unmount: (el: Element) => void}}
 */
export const legesPaymentStepPair = mountPairFor(
	() => import('./ShillinqLegesPaymentStep.vue'),
)

/**
 * Register the renderer. Safe to call more than once: the registry keeps the
 * last registration per provider.
 *
 * @param {(provider: string, renderer: object) => (() => void)} [register] The library's registration function (for tests).
 *
 * @return {() => void} Unregisters it again.
 *
 * @spec openspec/changes/archive/2026-12-07-leges-at-intake/tasks.md#task-2.2
 */
export function registerLegesPaymentStep(register = registerJourneyPaymentRenderer) {
	return register(LEGES_PAYMENT_PROVIDER, legesPaymentStepPair)
}
