<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  The customer profile of a booking, for the body of the Appointment detail
  page. The page reads one booking envelope from the bookings endpoint; this
  widget takes the parts the profile card needs and adds the Pipelinq link.

  @spec openspec/changes/declarative-pages-g1/specs/declarative-pages/spec.md
-->
<template>
	<PipelinqProfileCard
		:payload="payload"
		:booking="{ pipelinqContactId }"
		:pipelinqBaseUrl="pipelinqBaseUrl" />
</template>

<script>
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import PipelinqProfileCard from './PipelinqProfileCard.vue'

export default {
	name: 'BookingBridgeProfile',
	components: { PipelinqProfileCard },

	props: {
		/** The Pipelinq contact id the booking names, for the not-found hint. */
		pipelinqContactId: { type: String, default: '' },

		/** The linked Pipelinq contact, when the bridge found one. */
		contact: { type: Object, default: null },

		/** Why the contact could not be read, when it could not. */
		contactError: { type: String, default: '' },

		/** True while the booking has no Pipelinq contact linked. */
		notLinkedToPipelinq: { type: Boolean, default: false },
	},

	data() {
		return { pipelinqBaseUrl: '' }
	},

	computed: {
		/**
		 * The contact envelope the profile card reads.
		 *
		 * @spec openspec/changes/declarative-pages-g1/specs/declarative-pages/spec.md
		 * @return {object}
		 */
		payload() {
			return {
				contact: this.contact,
				contactError: this.contactError,
				notLinkedToPipelinq: this.notLinkedToPipelinq,
			}
		},
	},

	/**
	 * Read the Pipelinq base url; a failed read leaves the link hidden.
	 *
	 * @spec openspec/changes/declarative-pages-g1/specs/declarative-pages/spec.md
	 */
	async created() {
		try {
			const response = await axios.get(
				generateUrl('/apps/shillinq/api/settings/pipelinq'),
			)
			const url =
				response?.data?.baseUrl || response?.data?.pipelinqBaseUrl || ''
			this.pipelinqBaseUrl = typeof url === 'string' ? url : ''
		} catch {
			this.pipelinqBaseUrl = ''
		}
	},
}
</script>
