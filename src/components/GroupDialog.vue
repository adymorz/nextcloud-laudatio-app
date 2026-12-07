<!--
  - SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Group, User } from '../types'

import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { computed, ref, watch } from 'vue'
import { api, errorMessage } from '../api'
import { showErrorText } from '../toast'
import UserSelect from './UserSelect.vue'

const props = defineProps<{
	/** Group to edit, null to create a new one */
	group: Group | null
}>()

const emit = defineEmits<{
	saved: [group: Group]
}>()

const open = defineModel<boolean>('open', { required: true })

const name = ref('')
const responsible = ref<User[]>([])
const interested = ref<User[]>([])
const jubileeYears = ref('')
const saving = ref(false)

const valid = computed(() => name.value.trim() !== '' && responsible.value.length === 1)

watch(open, (isOpen) => {
	if (isOpen) {
		name.value = props.group?.name ?? ''
		// No responsible user after the former one was deleted or the group was imported
		responsible.value = props.group?.responsible ? [props.group.responsible] : []
		interested.value = props.group?.interested ?? []
		jubileeYears.value = props.group?.jubileeYears ?? ''
	}
}, { immediate: true })

/**
 * Creates or updates the group.
 */
async function save() {
	// Enter submits again while the first request runs: only the Save button
	// is disabled
	if (saving.value) {
		return
	}
	const responsibleUser = responsible.value[0]
	if (!valid.value || responsibleUser === undefined) {
		return
	}
	saving.value = true
	const input = {
		name: name.value,
		responsible: responsibleUser.id,
		interested: interested.value.map((user) => user.id),
		jubileeYears: jubileeYears.value.trim() === '' ? null : jubileeYears.value,
	}
	try {
		const saved = props.group === null
			? await api.createGroup(input)
			: await api.updateGroup(props.group.id, input)
		emit('saved', saved)
		open.value = false
	} catch (error) {
		showErrorText(errorMessage(error))
	} finally {
		saving.value = false
	}
}
</script>

<template>
	<NcDialog
		v-model:open="open"
		:name="group === null ? t('laudatio', 'New group') : t('laudatio', 'Edit group')"
		size="normal">
		<form class="form" @submit.prevent="save">
			<NcTextField v-model="name" :label="t('laudatio', 'Name')" required />
			<UserSelect
				id="laudatio-group-responsible"
				v-model="responsible"
				:input-label="t('laudatio', 'Responsible person')"
				required />
			<UserSelect
				id="laudatio-group-interested"
				v-model="interested"
				:input-label="t('laudatio', 'Interested persons (get the events for information)')"
				multiple />
			<NcTextField
				v-model="jubileeYears"
				:label="t('laudatio', 'Anniversary years')"
				:helper-text="t('laudatio', 'Comma-separated years of service, e.g. 5, 10, 25. Leave empty to use the global setting.')" />
			<button type="submit" hidden />
		</form>
		<template #actions>
			<NcButton @click="open = false">
				{{ t('laudatio', 'Cancel') }}
			</NcButton>
			<NcButton variant="primary" :disabled="!valid || saving" @click="save">
				{{ t('laudatio', 'Save') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<style scoped>
.form {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
}
</style>
