<!--
  - SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { n, t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { computed, ref, watch } from 'vue'
import { PLAIN } from '../l10n'

// As AddressExportService::MAX_REASON_LENGTH on the server
const MAX_REASON_LENGTH = 500
// The reason may stay in the audit log after the persons are deleted
const REASON_HINT = t('laudatio', 'Recorded in the audit log with every exported person and can\'t be changed afterwards. Describe the purpose without names, e.g. "Invitations to the annual meeting".', {}, PLAIN)

const props = defineProps<{
	/** Persons to export */
	count: number
	/** Of them, those without street, postal code or city */
	incomplete: number
	/** While the export runs */
	busy: boolean
}>()

const emit = defineEmits<{
	export: [reason: string]
}>()

const open = defineModel<boolean>('open', { required: true })

const reason = ref('')
const canExport = computed(() => reason.value.trim() !== '' && !props.busy)

// Every export has its own purpose
watch(open, (isOpen) => {
	if (isOpen) {
		reason.value = ''
	}
}, { immediate: true })

/**
 * Asks for the export with the reason.
 */
function submit() {
	if (canExport.value) {
		emit('export', reason.value.trim())
	}
}
</script>

<template>
	<NcDialog
		v-model:open="open"
		:name="t('laudatio', 'Export addresses')"
		size="small">
		<form class="form" @submit.prevent="submit">
			<p>
				{{ n('laudatio', 'Export the names and postal addresses of %n person?', 'Export the names and postal addresses of %n persons?', count) }}
				<template v-if="incomplete > 0">
					{{ n('laudatio', '%n of them has no complete address (street, postal code and city).', '%n of them have no complete address (street, postal code and city).', incomplete) }}
				</template>
			</p>
			<NcTextField
				v-model="reason"
				:label="t('laudatio', 'Reason for the export')"
				:helper-text="REASON_HINT"
				:maxlength="MAX_REASON_LENGTH"
				autocomplete="off"
				required />
			<button type="submit" hidden />
		</form>
		<template #actions>
			<NcButton @click="open = false">
				{{ t('laudatio', 'Cancel') }}
			</NcButton>
			<NcButton variant="primary" :disabled="!canExport" @click="submit">
				{{ t('laudatio', 'Export addresses') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<style scoped>
.form {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);
}
</style>
