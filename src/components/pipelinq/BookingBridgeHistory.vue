<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  The transaction history of a booking's customer, for the body of the
  Appointment detail page, with a Load more that reads the next page from the
  bookings endpoint.

  @spec openspec/changes/declarative-pages-g1/specs/declarative-pages/spec.md
-->
<template>
	<div>
		<KlantbeeldTimeline
			:payload="payload"
			:hasMore="hasMore"
			:loading="pagingLoading"
			@loadMore="onLoadMore" />
		<p
			v-if="pagingError"
			class="booking-bridge-history__error"
			data-testid="afspraak-detail-paging-error">
			{{ pagingError }}
		</p>
	</div>
</template>

<script>
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import KlantbeeldTimeline from './KlantbeeldTimeline.vue'

/**
 * The window a klantbeeld page covers.
 *
 * @param {object|null} page The klantbeeld page.
 * @param {object} fallback The window asked for.
 * @return {{limit: number, offset: number, unavailable: boolean}}
 */
function windowOf(page, fallback) {
	return {
		limit: page?.limit ?? fallback.limit,
		offset: page?.offset ?? fallback.offset,
		unavailable: page?.unavailable === true,
	}
}

/**
 * The klantbeeld the timeline reads, with the rows gathered so far.
 *
 * @param {object|null} first The first page as the endpoint answered it.
 * @param {{rows: Array, window: object}} gathered The rows so far and the window of the last page.
 * @return {object|null}
 */
function klantbeeldOf(first, gathered) {
	if (!first) {
		return null
	}
	const { rows, window } = gathered
	const empty = rows.length === 0 && window.unavailable !== true
	return { ...first, ...window, transactions: rows, empty }
}

export default {
	name: 'BookingBridgeHistory',
	components: { KlantbeeldTimeline },

	props: {
		/** The booking id, for the paged reads. */
		objectId: { type: String, required: true },

		/** The linked Pipelinq contact, which decides whether the history shows. */
		contact: { type: Object, default: null },

		/** Why the contact could not be read, when it could not. */
		contactError: { type: String, default: '' },

		/** True while the booking has no Pipelinq contact linked. */
		notLinkedToPipelinq: { type: Boolean, default: false },

		/** The first page of the customer's history, as the endpoint answered it. */
		klantbeeld: { type: Object, default: null },
	},

	data() {
		return {
			transactions: [],
			window: { limit: 0, offset: 0, unavailable: false },
			lastBatchSize: 0,
			pagingLoading: false,
			pagingError: '',
		}
	},

	computed: {
		/**
		 * The envelope the timeline reads: the contact and the history so far.
		 *
		 * @spec openspec/changes/declarative-pages-g1/specs/declarative-pages/spec.md
		 * @return {object}
		 */
		payload() {
			return {
				contact: this.contact,
				contactError: this.contactError,
				notLinkedToPipelinq: this.notLinkedToPipelinq,
				klantbeeld: klantbeeldOf(this.klantbeeld, {
					rows: this.transactions,
					window: this.window,
				}),
			}
		},

		/**
		 * Whether the last page was full, so another may follow.
		 *
		 * @spec openspec/changes/declarative-pages-g1/specs/declarative-pages/spec.md
		 * @return {boolean}
		 */
		hasMore() {
			const k = this.payload.klantbeeld
			if (!k || k.unavailable === true) {
				return false
			}
			const limit = Number(k.limit) || 0
			return limit > 0 && this.lastBatchSize >= limit
		},
	},

	watch: {
		klantbeeld: {
			immediate: true,
			/**
			 * Restart the history from a freshly loaded first page.
			 *
			 * @spec openspec/changes/declarative-pages-g1/specs/declarative-pages/spec.md
			 * @param {object|null} k The first page.
			 */
			handler(k) {
				const rows = Array.isArray(k?.transactions) ? k.transactions : []
				this.transactions = rows.slice()
				this.lastBatchSize = rows.length
				this.window = windowOf(k, { limit: 0, offset: 0 })
				this.pagingError = ''
			},
		},
	},

	methods: {
		/**
		 * Read the next page of the history and append it.
		 *
		 * @spec openspec/changes/declarative-pages-g1/specs/declarative-pages/spec.md
		 * @param {{limit: number, offset: number}} requested The window to read.
		 */
		async onLoadMore(requested) {
			if (this.pagingLoading) {
				return
			}
			this.pagingLoading = true
			this.pagingError = ''
			try {
				const url = generateUrl(
					`/apps/shillinq/api/v1/bookings/${encodeURIComponent(this.objectId)}`,
				)
				const response = await axios.get(url, { params: requested })
				this.appendPage(response?.data?.klantbeeld, requested)
			} catch (e) {
				this.pagingError =
					e?.response?.data?.error
					|| t('shillinq', 'Failed to load more transactions')
			} finally {
				this.pagingLoading = false
			}
		},

		/**
		 * Append one page of rows and move the window to it.
		 *
		 * @spec openspec/changes/declarative-pages-g1/specs/declarative-pages/spec.md
		 * @param {object|undefined} next The klantbeeld page the endpoint answered.
		 * @param {{limit: number, offset: number}} requested The window asked for.
		 */
		appendPage(next, requested) {
			if (!Array.isArray(next?.transactions)) {
				return
			}
			this.transactions = this.transactions.concat(next.transactions)
			this.lastBatchSize = next.transactions.length
			this.window = windowOf(next, requested)
		},
	},
}
</script>

<style scoped>
.booking-bridge-history__error {
	color: var(--color-error-text);
	padding: 0.5rem 0;
}
</style>
