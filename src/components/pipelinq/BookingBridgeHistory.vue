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
		payload() {
			const k = this.klantbeeld
			return {
				contact: this.contact,
				contactError: this.contactError,
				notLinkedToPipelinq: this.notLinkedToPipelinq,
				klantbeeld: k
					? {
							...k,
							...this.window,
							transactions: this.transactions,
							empty:
								this.transactions.length === 0
								&& this.window.unavailable !== true,
						}
					: null,
			}
		},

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
			handler(k) {
				const rows = Array.isArray(k?.transactions) ? k.transactions : []
				this.transactions = rows.slice()
				this.lastBatchSize = rows.length
				this.window = {
					limit: k?.limit ?? 0,
					offset: k?.offset ?? 0,
					unavailable: k?.unavailable === true,
				}
				this.pagingError = ''
			},
		},
	},

	methods: {
		async onLoadMore({ limit, offset }) {
			if (this.pagingLoading) {
				return
			}
			this.pagingLoading = true
			this.pagingError = ''
			try {
				const url = generateUrl(
					`/apps/shillinq/api/v1/bookings/${encodeURIComponent(this.objectId)}`,
				)
				const response = await axios.get(url, { params: { limit, offset } })
				const next = response?.data?.klantbeeld
				if (next && Array.isArray(next.transactions)) {
					this.transactions = this.transactions.concat(next.transactions)
					this.lastBatchSize = next.transactions.length
					this.window = {
						limit: next.limit ?? limit,
						offset: next.offset ?? offset,
						unavailable: next.unavailable === true,
					}
				}
			} catch (e) {
				this.pagingError =
					e?.response?.data?.error
					|| t('shillinq', 'Failed to load more transactions')
			} finally {
				this.pagingLoading = false
			}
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
