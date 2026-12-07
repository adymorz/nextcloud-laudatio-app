<!--
  - SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { PersonDetail, PersonInput } from '../types'

import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { computed, reactive, ref, watch } from 'vue'
import { api, errorMessage } from '../api'
import { endDateTyping, holdBackCompletedDate } from '../dateCompletion'
import { isCompleteDate, parseIsoDate, toIsoDate } from '../dates'
import DateField from './DateField.vue'
import { showErrorText } from '../toast'

const props = defineProps<{
	/** Person to edit, null to create a new one */
	person: PersonDetail | null
}>()

const emit = defineEmits<{
	saved: [person: PersonDetail]
}>()

const open = defineModel<boolean>('open', { required: true })

const firstName = ref('')
const lastName = ref('')
const dateOfBirth = ref<Date | null>(null)
const notes = ref('')
const contact = reactive({
	street: '',
	streetNumber: '',
	postalCode: '',
	city: '',
	country: '',
	mobilePhone: '',
	otherPhone: '',
	email: '',
})
type ContactField = keyof typeof contact
const contactFields = Object.keys(contact) as ContactField[]
const saving = ref(false)
const form = ref<HTMLFormElement | null>(null)

const valid = computed(() => firstName.value.trim() !== '' && lastName.value.trim() !== '')
// Saving then deletes all birthdays of the person, also past ones
const removingDateOfBirth = computed(() => !!props.person?.dateOfBirth && dateOfBirth.value === null)

watch(open, (isOpen) => {
	if (isOpen) {
		firstName.value = props.person?.firstName ?? ''
		lastName.value = props.person?.lastName ?? ''
		dateOfBirth.value = props.person?.dateOfBirth ? parseIsoDate(props.person.dateOfBirth) : null
		notes.value = props.person?.notes ?? ''
		for (const field of contactFields) {
			contact[field] = props.person?.[field] ?? ''
		}
	}
}, { immediate: true })

/**
 * @param value Entered text
 */
function optional(value: string): string | null {
	return value.trim() === '' ? null : value
}

/**
 * Creates or updates the person.
 */
async function save() {
	// Enter submits again while the first request runs: only the Save button
	// is disabled
	if (saving.value) {
		return
	}
	// Firefox only reports a digit typed over the date of birth when the field
	// loses focus, e.g. with Enter. The browser may also have completed the
	// date as the field lost focus: show it before saving.
	endDateTyping()
	if (holdBackCompletedDate()) {
		return
	}
	// The form has novalidate, so that Enter reaches save() while Firefox
	// still waits for a digit. The browser checks the form here instead, for
	// Enter and Save: empty names, an incomplete date
	if (!form.value?.reportValidity() || !valid.value) {
		return
	}
	if (dateOfBirth.value !== null && !isCompleteDate(dateOfBirth.value)) {
		return
	}
	saving.value = true
	const input: PersonInput = {
		firstName: firstName.value,
		lastName: lastName.value,
		dateOfBirth: dateOfBirth.value === null ? null : toIsoDate(dateOfBirth.value),
		notes: optional(notes.value),
		street: optional(contact.street),
		streetNumber: optional(contact.streetNumber),
		postalCode: optional(contact.postalCode),
		city: optional(contact.city),
		country: optional(contact.country),
		mobilePhone: optional(contact.mobilePhone),
		otherPhone: optional(contact.otherPhone),
		email: optional(contact.email),
	}
	try {
		const saved = props.person === null
			? await api.createPerson(input)
			: await api.updatePerson(props.person.id, input)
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
		:name="person === null ? t('laudatio', 'New person') : t('laudatio', 'Edit person')"
		size="normal">
		<form
			ref="form"
			class="form"
			novalidate
			@submit.prevent="save">
			<NcTextField v-model="firstName" :label="t('laudatio', 'First name')" required />
			<NcTextField v-model="lastName" :label="t('laudatio', 'Last name')" required />
			<DateField
				id="laudatio-date-of-birth"
				v-model="dateOfBirth"
				:max="new Date()"
				:label="t('laudatio', 'Date of birth')" />
			<p class="form__hint">
				{{ t('laudatio', 'Voluntary: leave empty if the person doesn\'t want to share it. Without a date of birth, no birthdays are generated.') }}
			</p>
			<NcButton v-if="dateOfBirth !== null" variant="tertiary" @click="dateOfBirth = null">
				{{ t('laudatio', 'Remove date of birth') }}
			</NcButton>
			<NcNoteCard v-if="removingDateOfBirth" type="warning">
				{{ t('laudatio', 'Saving deletes all birthdays of this person, also past ones, so they disappear from "Upcoming" and the calendars. Reminder emails that were already sent cannot be recalled.') }}
			</NcNoteCard>
			<div class="form__row form__row--street">
				<NcTextField v-model="contact.street" :label="t('laudatio', 'Street')" autocomplete="off" />
				<NcTextField v-model="contact.streetNumber" :label="t('laudatio', 'House number')" autocomplete="off" />
			</div>
			<div class="form__row form__row--city">
				<NcTextField v-model="contact.postalCode" :label="t('laudatio', 'Postal code')" autocomplete="off" />
				<NcTextField v-model="contact.city" :label="t('laudatio', 'City')" autocomplete="off" />
			</div>
			<NcTextField v-model="contact.country" :label="t('laudatio', 'Country')" autocomplete="off" />
			<NcTextField
				v-model="contact.mobilePhone"
				type="tel"
				:label="t('laudatio', 'Mobile phone')"
				autocomplete="off" />
			<NcTextField
				v-model="contact.otherPhone"
				type="tel"
				:label="t('laudatio', 'Additional phone number')"
				autocomplete="off" />
			<NcTextField
				v-model="contact.email"
				type="email"
				:label="t('laudatio', 'Email')"
				autocomplete="off" />
			<NcTextArea
				v-model="notes"
				:label="t('laudatio', 'Notes')"
				:helper-text="t('laudatio', 'Date of birth, address, phone numbers, email address and notes are only visible to managers and the responsible persons of the person\'s groups. Interested persons see the name, the functions and the day of the birthday.')"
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

.form__hint {
	margin-top: calc(var(--default-grid-baseline) * -2);
	color: var(--color-text-maxcontrast);
}

.form__row {
	display: grid;
	gap: calc(var(--default-grid-baseline) * 2);
}

.form__row--street {
	grid-template-columns: 1fr 9em;
}

.form__row--city {
	grid-template-columns: 9em 1fr;
}
</style>
