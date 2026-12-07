<!--
  - SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<!--
  - A date field of the browser, used instead of NcDateTimePickerNative: as soon
  - as a part of the date is incomplete, e.g. after the 0 of 06, that one puts
  - the last complete date back, so a date typed over another one comes out
  - wrong. A partly typed date stays as typed, also in Firefox, see
  - keepValueAttribute(). Attributes such as id, class, disabled and the focus
  - and blur listeners go to NcInputField.
  -->

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import NcInputField from '@nextcloud/vue/components/NcInputField'
import { computed, onMounted, ref, useTemplateRef, watch } from 'vue'
import { noteCompletedOnBlur } from '../dateCompletion'
import { isCompleteDate, parseIsoDate, toIsoDate } from '../dates'

// Shown when the browser completed the date with the click on Save or Enter, see dateCompletion.ts
const COMPLETED_HINT = t('laudatio', 'The browser completed the date. Check it, then save again.')

const props = defineProps<{
	label: string
	min?: Date | null
	max?: Date | null
	/** Below the field, unless it explains a completed date */
	helperText?: string
	error?: boolean
}>()

// null while the field is empty, an invalid date while a date is partly typed
const model = defineModel<Date | null>({ required: true })

const field = useTemplateRef<InstanceType<typeof NcInputField>>('field')

// The last key that changed the date in the field, e.g. '0', see noteKey()
let lastKey = ''
// Saving was held back for a date the browser completed
const completedHint = ref(false)

// While a date is partly typed the browser gives '' as value, so Vue leaves the field alone
const value = computed(() => isCompleteDate(model.value) ? toIsoDate(model.value) : '')

/**
 * @param date A limit of the field
 */
function limit(date: Date | null | undefined): string | undefined {
	return date !== undefined && isCompleteDate(date) ? toIsoDate(date) : undefined
}

/**
 * The input element of the field.
 */
function input(): HTMLInputElement | null {
	return (field.value?.$el as HTMLElement | undefined)?.querySelector('input') ?? null
}

/**
 * Notes a key that changes the date, not e.g. Shift after a 0. Noted as the
 * key goes down: in fast typing, Enter may complete the date before the 0
 * comes up.
 *
 * @param event Keydown event of the input element
 */
function noteKey(event: KeyboardEvent) {
	if (/^\d$/.test(event.key) || event.key === 'Backspace' || event.key === 'Delete') {
		lastKey = event.key
		// The explanation of a completed date no longer applies
		completedHint.value = false
	}
}

/**
 * Takes the date of the field. Also called on keyup: the browser sends no
 * input event while an empty field is partly typed, as its value stays ''.
 *
 * @param event Input or keyup event of the input element
 */
function sync(event: Event) {
	const target = event.target as HTMLInputElement
	// The date changed, e.g. also with the calendar: the explanation of a
	// completed date no longer applies. Also for the completion itself, as it
	// comes before the hold-back that explains it. A keyup leaves it, as the
	// 0 may come up after Enter brought the explanation.
	if (event.type === 'input') {
		completedHint.value = false
	}
	if (target.value !== '') {
		if (!isCompleteDate(model.value) || toIsoDate(model.value) !== target.value) {
			// Chromium turns a lone 0 in the month or day into 01 as the field
			// loses focus. model.value is still the date before, until the
			// parent renders again.
			if (lastKey === '0' && model.value !== null && !isCompleteDate(model.value) && document.activeElement !== target) {
				noteCompletedOnBlur(showCompleted)
			}
			model.value = parseIsoDate(target.value)
		}
	} else if (target.validity.badInput) {
		if (model.value === null || isCompleteDate(model.value)) {
			model.value = new Date(Number.NaN)
		}
	} else if (model.value !== null) {
		model.value = null
	}
}

/**
 * Explains why the click on Save didn't save, and shows the completed date.
 */
function showCompleted() {
	completedHint.value = true
	input()?.focus()
}

// Emptied from outside, e.g. with a button: also remove the parts typed so far
// and the explanation. Not on every change of the date: with Enter, the
// browser completes the date and Save is held back in one go.
watch(model, (date) => {
	if (date === null) {
		completedHint.value = false
		const element = input()
		if (element?.validity.badInput) {
			element.value = ''
		}
	}
})

/**
 * Vue writes the value attribute of an input on every render of NcInputField,
 * also when it stays the same (runtime-dom patchProp, vuejs/core #1471 and
 * #6007). Firefox then empties a partly typed date, e.g. after Backspace in
 * the month. The attribute is only the value of a form reset, so this input
 * ignores it; Vue still sets the value itself when the date changes.
 *
 * @param element The input element of the field
 */
function keepValueAttribute(element: HTMLInputElement) {
	const setAttribute = element.setAttribute.bind(element)
	const removeAttribute = element.removeAttribute.bind(element)
	element.setAttribute = (name: string, attributeValue: string) => {
		if (name !== 'value') {
			setAttribute(name, attributeValue)
		}
	}
	element.removeAttribute = (name: string) => {
		if (name !== 'value') {
			removeAttribute(name)
		}
	}
}

onMounted(() => {
	const element = input()
	if (element !== null) {
		keepValueAttribute(element)
	}
})
</script>

<template>
	<NcInputField
		ref="field"
		class="date-field"
		type="date"
		:model-value="value"
		:label="props.label"
		:helper-text="completedHint ? COMPLETED_HINT : props.helperText"
		:error="props.error"
		:min="limit(props.min)"
		:max="limit(props.max)"
		@input="sync"
		@keydown="noteKey"
		@keyup="sync" />
</template>

<style scoped>
/* The calendar of the browser follows the theme of Nextcloud, as in NcDateTimePickerNative */
[data-theme-light] .date-field,
[data-themes*='light'] .date-field {
	color-scheme: light;
}

[data-theme-dark] .date-field,
[data-themes*='dark'] .date-field {
	color-scheme: dark;
}

@media (prefers-color-scheme: light) {
	[data-theme-default] .date-field,
	[data-themes*='default'] .date-field {
		color-scheme: light;
	}
}

@media (prefers-color-scheme: dark) {
	[data-theme-default] .date-field,
	[data-themes*='default'] .date-field {
		color-scheme: dark;
	}
}
</style>
