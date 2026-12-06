<!--
  - SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<!--
  - A date field of the browser, used instead of NcDateTimePickerNative: as soon
  - as a part of the date is incomplete, e.g. after the 0 of 06, that one puts
  - the last complete date back, so a date typed over another one comes out
  - wrong. Attributes such as id, class, disabled, error, helper-text and the
  - focus and blur listeners go to NcInputField.
  -->

<script setup lang="ts">
import NcInputField from '@nextcloud/vue/components/NcInputField'
import { computed, useTemplateRef, watch } from 'vue'
import { isCompleteDate, parseIsoDate, toIsoDate } from '../dates'

const props = defineProps<{
	label: string
	min?: Date | null
	max?: Date | null
}>()

// null while the field is empty, an invalid date while a date is partly typed
const model = defineModel<Date | null>({ required: true })

const field = useTemplateRef<InstanceType<typeof NcInputField>>('field')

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
 * Takes the date of the field. Also called on keyup: the browser sends no
 * input event while an empty field is partly typed, as its value stays ''.
 *
 * @param event Input or keyup event of the input element
 */
function sync(event: Event) {
	const target = event.target as HTMLInputElement
	if (target.value !== '') {
		if (!isCompleteDate(model.value) || toIsoDate(model.value) !== target.value) {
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

// Emptied from outside, e.g. with a button: also remove the parts typed so far
watch(model, (date) => {
	const element = input()
	if (date === null && element?.validity.badInput) {
		element.value = ''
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
		:min="limit(props.min)"
		:max="limit(props.max)"
		@input="sync"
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
