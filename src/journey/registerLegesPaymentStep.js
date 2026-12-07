// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Register shillinq as the provider of `payment` journey steps
// (ADR-085 Decision 8, leges-at-intake 2.2). The renderer loads as a chunk of
// its own, only when a journey reaches a payment step for `shillinq`.
//
// Scope: nextcloud-vue keeps its renderers in a module-level map, so this
// registration reaches the CnJourney of the bundle it runs in. A journey
// mounted by another app's bundle (portaliq, portaliq#617) needs the library
// to share renderers across bundles; that is recorded under task 2.2.

import { registerJourneyPaymentRenderer } from '@conduction/nextcloud-vue'
import { defineAsyncComponent } from 'vue'

/**
 * The provider id a `payment` step names to reach shillinq.
 *
 * @type {string}
 */
export const LEGES_PAYMENT_PROVIDER = 'shillinq'

/**
 * Register the renderer. Safe to call more than once: the last call wins and
 * the earlier one is replaced, as the library's registry does.
 *
 * @param {(provider: string, component: object) => (() => void)} [register] The library's registration function (for tests).
 *
 * @return {() => void} Unregisters it again.
 *
 * @spec openspec/changes/leges-at-intake/tasks.md#task-2.2
 */
export function registerLegesPaymentStep(register = registerJourneyPaymentRenderer) {
	return register(
		LEGES_PAYMENT_PROVIDER,
		defineAsyncComponent(() => import('./ShillinqLegesPaymentStep.vue')),
	)
}
