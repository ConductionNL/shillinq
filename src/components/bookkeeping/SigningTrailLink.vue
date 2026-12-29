<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Signing trail link

 `actionsComponent` of the manifest-driven BookkeepingAuditTrail page
 (REQ-SIGN-007): the Signing audit trail has no menu entry of its own any
 more, so the page that replaces it in the menu links to it from its header.

 @spec openspec/specs/shillinq-delegate-signing/spec.md
-->
<template>
	<router-link
		class="signing-trail-link"
		data-testid="signing-trail-link"
		:to="{ name: 'BookkeepingSigningTrail' }">
		{{ t('shillinq', 'Signing audit trail') }}
	</router-link>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'

export default {
	name: 'SigningTrailLink',

	methods: {
		t,
	},
}
</script>
