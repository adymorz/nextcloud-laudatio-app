<!--
  - SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Group, Slice } from '../types'

import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { computed, ref, watch } from 'vue'
import { api, errorMessage } from '../api'
import { endDateTyping, holdBackCompletedDate } from '../dateCompletion'
import { isCompleteDate, parseIsoDate, toIsoDate } from '../dates'
import DateField from './DateField.vue'
import { showErrorText } from '../toast'

interface FunctionOption {
	id: number
	label: string
}

const props = defineProps<{
	personId: number
	/** Slice to edit, null to add a new one */
	slice: Slice | null
	groups: Group[]
}>()

const emit = defineEmits<{
	saved: [slice: Slice]
}>()

const open = defineModel<boolean>('open', { required: true })

const options = computed<FunctionOption[]>(() => props.groups.flatMap((group) => group.functions.map((fn) => ({
	id: fn.id,
	label: `${fn.name} (${group.name})`,
}))))

const fn = ref<FunctionOption | null>(null)
const startDate = ref<Date | null>(null)
const endDate = ref<Date | null>(null)
const startDateSource = ref('')
const endDateSource = ref('')
const notes = ref('')
const saving = ref(false)
const form = ref<HTMLFormElement | null>(null)

// A partly typed date is invalid, not the previous one
const valid = computed(() => fn.value !== null
	&& isCompleteDate(startDate.value)
	&& (endDate.value === null || isCompleteDate(endDate.value)))

watch(open, (isOpen) => {
	if (isOpen) {
		fn.value = options.value.find((option) => option.id === props.slice?.functionId) ?? null
		startDate.value = props.slice ? parseIsoDate(props.slice.startDate) : null
		endDate.value = props.slice?.endDate ? parseIsoDate(props.slice.endDate) : null
		startDateSource.value = props.slice?.startDateSource ?? ''
		endDateSource.value = props.slice?.endDateSource ?? ''
		notes.value = props.slice?.notes ?? ''
	}
}, { immediate: true })

/**
 * @param value Entered text
 */
function optional(value: string): string | null {
	return value.trim() === '' ? null : value
}

/**
 * Adds or updates the term.
 */
async function save() {
	// Enter submits again while the first request runs: only the Save button
	// is disabled
	if (saving.value) {
		return
	}
	// Firefox only reports a digit typed over a date when the field loses
	// focus, e.g. with Enter. The browser may also have completed a date as
	// its field lost focus: show it before saving.
	endDateTyping()
	if (holdBackCompletedDate()) {
		return
	}
	// The form has novalidate, so that Enter reaches save() while Firefox
	// still waits for a digit. The browser checks the form here instead, for
	// Enter, which bypasses the disabled Save button: an incomplete date
	if (!form.value?.reportValidity()) {
		return
	}
	const start = startDate.value
	const end = endDate.value
	if (fn.value === null || !isCompleteDate(start) || (end !== null && !isCompleteDate(end))) {
		return
	}
	saving.value = true
	const input = {
		functionId: fn.value.id,
		startDate: toIsoDate(start),
		endDate: end === null ? null : toIsoDate(end),
		startDateSource: optional(startDateSource.value),
		endDateSource: optional(endDateSource.value),
		notes: optional(notes.value),
	}
	try {
		const saved = props.slice === null
			? await api.createSlice(props.personId, input)
			: await api.updateSlice(props.slice.id, input)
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
		:name="slice === null ? t('laudatio', 'Assign function') : t('laudatio', 'Edit term')"
		size="normal">
		<form
			ref="form"
			class="form"
			novalidate
			@submit.prevent="save">
			<NcSelect
				v-model="fn"
				:options="options"
				:input-label="t('laudatio', 'Function')"
				:clearable="false"
				label="label" />
			<DateField
				id="laudatio-slice-start"
				v-model="startDate"
				:label="t('laudatio', 'Start date')" />
			<NcTextField v-model="startDateSource" :label="t('laudatio', 'Source of start date')" autocomplete="off" />
			<DateField
				id="laudatio-slice-end"
				v-model="endDate"
				:min="startDate"
				:label="t('laudatio', 'End date (leave empty while active)')" />
			<NcButton v-if="endDate !== null" variant="tertiary" @click="endDate = null">
				{{ t('laudatio', 'Remove end date') }}
			</NcButton>
			<NcTextField v-model="endDateSource" :label="t('laudatio', 'Source of end date')" autocomplete="off" />
			<NcTextArea
				v-model="notes"
				:label="t('laudatio', 'Notes')"
				:helper-text="t('laudatio', 'Sources and notes are only visible to managers and the responsible persons of the person\'s groups. They are printed on the data sheet that is handed to the person.')"
				resize="vertical" />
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
