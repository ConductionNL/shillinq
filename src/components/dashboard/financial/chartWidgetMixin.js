// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Shared plumbing for the financial dashboard chart widgets: slot
// props from CnDashboardPage, the fetch-once data layer, the
// trailing-12-months window and the per-widget Refresh-bus hookup.

import axios from '@nextcloud/axios'
import { subscribe, unsubscribe } from '@nextcloud/event-bus'
import { generateUrl } from '@nextcloud/router'
import { ref } from 'vue'
import { lastMonths, monthLabel, monthsInRange } from './financialSeries.js'
import { useFinancialData } from './useFinancialData.js'

export const TRAILING_MONTHS = 12

/**
 * The injected date range, unwrapped when it is a ref (the options-API
 * inject may give either shape).
 *
 * @param {unknown} injected The injected value.
 * @return {unknown} The range.
 */
function unwrapRange(injected) {
	return injected && typeof injected === 'object' && 'value' in injected
		? injected.value
		: injected
}

/**
 * The month keys of a range with both bounds, else none.
 *
 * @param {unknown} range The date range.
 * @return {string[]}
 */
function rangeMonths(range) {
	return range && range.from && range.to ? monthsInRange(range.from, range.to) : []
}

export default {
	props: {
		/** Layout item from CnDashboardPage's widget slot scope. */
		item: { type: Object, default: null },
		/** Widget definition from CnDashboardPage's widget slot scope. */
		widget: { type: Object, default: null },
	},

	inject: {
		// Provided by CnDashboardPage when dateRange.enabled is true.
		// May arrive as a raw ref or already unwrapped — both shapes are
		// handled in the `months` computed below.
		cnDashboardDateRange: { default: () => ref(null) },
	},

	// ⚠️ This used to be a `setup()` on the MIXIN returning
	// `{ loading, financialData, load, reload }`.
	//
	// Vue 3 does NOT merge `setup` from a mixin — `setupComponent` reads
	// `Component.setup` off the component itself and mixin options are merged
	// by `resolveMergedOptions`, which has no `setup` strategy. So the whole
	// block was silently dropped: `this.load` became undefined and the
	// `mounted()` hook below died with `TypeError: this.load is not a
	// function`. No build error, no lint error — the widget just never
	// fetched.
	//
	// `useFinancialData()` is module-scoped (its refs and the in-flight
	// promise are module singletons, and it neither injects nor registers a
	// lifecycle hook), so it can be called from a computed/method as often as
	// we like and always returns the same state. That makes the mixin pure
	// Options API, which mixins do support.

	computed: {
		/** @return {boolean} Whether the shared fetch is in flight. */
		loading() {
			return useFinancialData().loading.value
		},
		/** @return {object|null} The shared dashboard payload. */
		financialData() {
			return useFinancialData().data.value
		},
		/** @return {string[]} Month keys for the current date range, ascending. */
		months() {
			const ms = rangeMonths(unwrapRange(this.cnDashboardDateRange))
			return ms.length > 0 ? ms : lastMonths(TRAILING_MONTHS)
		},
		/** @return {string[]} Localised x-axis labels. */
		monthLabels() {
			return this.months.map(monthLabel)
		},
		/** @return {object|null} Shared GL-derived monthly series. */
		glSeries() {
			return this.ledgerSeries
		},
	},
	data() {
		return { ledgerSeries: null }
	},
	watch: {
		months: {
			immediate: true,
			handler() {
				this.loadLedgerSeries()
			},
		},
	},
	methods: {
		/**
		 * Read the monthly series of the charted months from the server, where
		 * the report engine computes it. An answer for an older range is dropped.
		 *
		 * @return {Promise<void>}
		 */
		async loadLedgerSeries() {
			const months = this.months
			const key = months.join()
			const last = months[months.length - 1]
			const [year, month] = last.split('-').map(Number)
			const day = String(new Date(year, month, 0).getDate()).padStart(2, '0')
			try {
				const response = await axios.get(
					generateUrl('/apps/shillinq/api/dashboard/financial-series'),
					{ params: { from: `${months[0]}-01`, to: `${last}-${day}` } },
				)
				if (this.months.join() === key) this.ledgerSeries = response.data
			} catch {
				if (this.months.join() === key) this.ledgerSeries = null
			}
		},
		/**
		 * Trigger the shared fetch-once load (no-op if already in flight).
		 *
		 * @return {Promise<object>} The shared in-flight promise.
		 */
		load() {
			return useFinancialData().load()
		},
		/**
		 * Drop the shared cache and refetch into the same refs.
		 *
		 * @return {Promise<object>} The new in-flight promise.
		 */
		reload() {
			return useFinancialData().reload()
		},
	},

	mounted() {
		this.load()
		this._onRefresh = (payload) => {
			if (payload?.widgetId === this.item?.widgetId) this.reload()
		}
		subscribe('cn:widget:refresh', this._onRefresh)
	},

	beforeUnmount() {
		unsubscribe('cn:widget:refresh', this._onRefresh)
	},
}
