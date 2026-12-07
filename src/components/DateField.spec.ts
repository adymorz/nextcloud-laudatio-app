/**
 * SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { VueWrapper } from '@vue/test-utils'

import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import { h, nextTick, ref } from 'vue'
import { endDateTyping, holdBackCompletedDate } from '../dateCompletion'
import { isCompleteDate, parseIsoDate, toIsoDate } from '../dates'
import DateField from './DateField.vue'

const HINT = 'The browser completed the date. Check it, then save again.'

const mounted: VueWrapper[] = []

afterEach(() => {
	// A completion that a test left noted is forgotten at the next press
	document.dispatchEvent(new Event('pointerdown'))
	for (const wrapper of mounted.splice(0)) {
		wrapper.unmount()
	}
})

/**
 * Mounts the field in a parent that binds the date with v-model.
 *
 * @param initial Date of the field at the start
 */
function mountField(initial: Date | null) {
	const date = ref<Date | null>(initial)
	const wrapper = mount(() => h(DateField, {
		label: 'Date',
		modelValue: date.value,
		'onUpdate:modelValue': (value: Date | null) => {
			date.value = value
		},
	}), { attachTo: document.body })
	mounted.push(wrapper)
	return { date, wrapper, input: wrapper.get('input').element }
}

/**
 * Sets what the browser reports for the field.
 *
 * @param input The input element
 * @param value Its value, '' while a date is partly typed
 * @param badInput Whether a date is partly typed
 */
function report(input: HTMLInputElement, value: string, badInput: boolean) {
	Object.defineProperty(input, 'validity', { configurable: true, value: { badInput } })
	input.value = value
	input.dispatchEvent(new Event('input'))
}

/**
 * Presses and releases a key that doesn't change the date.
 *
 * @param input The input element
 * @param key The key
 */
function press(input: HTMLInputElement, key: string) {
	input.dispatchEvent(new KeyboardEvent('keydown', { key }))
	input.dispatchEvent(new KeyboardEvent('keyup', { key }))
}

/**
 * Types a lone digit over a part of the date, as Chromium reports it: the
 * key goes down, the field has no value and bad input, the key comes up.
 *
 * @param input The input element
 * @param key The digit typed
 */
async function typeLoneDigit(input: HTMLInputElement, key: string) {
	input.focus()
	input.dispatchEvent(new KeyboardEvent('keydown', { key }))
	report(input, '', true)
	input.dispatchEvent(new KeyboardEvent('keyup', { key }))
	await nextTick()
}

/**
 * Mounts a field in which a lone 0 in the month was completed to 01 by a
 * click on Save, which was held back.
 */
async function heldBackAfterLoneZero() {
	const mount = mountField(parseIsoDate('2001-11-02'))
	await typeLoneDigit(mount.input, '0')
	mount.input.blur()
	report(mount.input, '2001-01-02', false)
	await nextTick()
	expect(holdBackCompletedDate()).toBe(true)
	await nextTick()
	expect(mount.wrapper.text()).toContain(HINT)
	return mount
}

describe('DateField', () => {
	it('keeps the value attribute while a date is partly typed', async () => {
		const { date, wrapper, input } = mountField(parseIsoDate('2021-12-31'))
		expect(input.getAttribute('value')).toBe('2021-12-31')

		report(input, '', true)
		await nextTick()

		// The field rendered again with the partly typed date: Firefox would
		// empty all parts if Vue wrote the attribute
		expect(date.value).not.toBeNull()
		expect(isCompleteDate(date.value)).toBe(false)
		expect(wrapper.get('input').element).toBe(input)
		expect(input.getAttribute('value')).toBe('2021-12-31')
	})

	it('takes a date set from outside', async () => {
		const { date, input } = mountField(parseIsoDate('2021-12-31'))
		report(input, '', true)
		await nextTick()

		date.value = parseIsoDate('2022-01-15')
		await nextTick()

		expect(input.value).toBe('2022-01-15')
	})

	it('takes a date the browser completed', async () => {
		const { date, input } = mountField(parseIsoDate('2021-12-31'))
		report(input, '2021-10-31', false)
		await nextTick()

		expect(date.value === null ? null : toIsoDate(date.value)).toBe('2021-10-31')
	})

	it('holds Save back after a lone 0 the browser completed to 01, and says why', async () => {
		const { date, wrapper, input } = mountField(parseIsoDate('2001-11-02'))
		await typeLoneDigit(input, '0')

		// The click on Save takes the focus, the browser makes 01 of the 0
		input.blur()
		report(input, '2001-01-02', false)
		await nextTick()
		expect(date.value === null ? null : toIsoDate(date.value)).toBe('2001-01-02')
		expect(wrapper.text()).not.toContain('The browser completed the date')

		expect(holdBackCompletedDate()).toBe(true)
		await nextTick()
		expect(wrapper.text()).toContain(HINT)
		expect(document.activeElement).toBe(input)

		// The next click saves, and changing the date removes the message
		expect(holdBackCompletedDate()).toBe(false)
		report(input, '2001-02-02', false)
		await nextTick()
		expect(wrapper.text()).not.toContain('The browser completed the date')
	})

	it('holds Save back and says why when Enter ends the typing of a lone 0', async () => {
		const { date, wrapper, input } = mountField(parseIsoDate('2001-11-22'))
		await typeLoneDigit(input, '0')
		// The browser makes 01 of the 0 as the field loses focus
		input.addEventListener('blur', () => report(input, '2001-01-22', false), { once: true })

		// save() after Enter: the date changes and Save is held back in one go
		endDateTyping()
		expect(holdBackCompletedDate()).toBe(true)
		await nextTick()

		expect(date.value === null ? null : toIsoDate(date.value)).toBe('2001-01-22')
		expect(wrapper.text()).toContain(HINT)
		expect(document.activeElement).toBe(input)
	})

	it('holds Save back and says why when Enter comes before the 0 is released', async () => {
		const { date, wrapper, input } = mountField(parseIsoDate('2001-11-22'))
		input.focus()
		input.dispatchEvent(new KeyboardEvent('keydown', { key: '0' }))
		report(input, '', true)
		await nextTick()
		input.addEventListener('blur', () => report(input, '2001-01-22', false), { once: true })

		// Enter goes down, save() ends the typing, then the 0 comes up
		endDateTyping()
		expect(holdBackCompletedDate()).toBe(true)
		input.dispatchEvent(new KeyboardEvent('keyup', { key: '0' }))
		await nextTick()

		expect(date.value === null ? null : toIsoDate(date.value)).toBe('2001-01-22')
		expect(wrapper.text()).toContain(HINT)
	})

	it('keeps the explanation for keys that don\'t change the date', async () => {
		const { wrapper, input } = await heldBackAfterLoneZero()

		press(input, 'Shift')
		await nextTick()
		expect(wrapper.text()).toContain(HINT)

		press(input, '5')
		await nextTick()
		expect(wrapper.text()).not.toContain(HINT)
	})

	it('removes the explanation when the date is emptied from outside', async () => {
		const { date, wrapper } = await heldBackAfterLoneZero()

		date.value = null
		await nextTick()

		expect(wrapper.text()).not.toContain(HINT)
	})

	it('holds Save back after a lone 0 followed by keys that don\'t change the date', async () => {
		const { input } = mountField(parseIsoDate('2001-11-02'))
		await typeLoneDigit(input, '0')
		for (const key of ['o', 'Shift', 'Control']) {
			press(input, key)
		}

		input.blur()
		report(input, '2001-01-02', false)
		await nextTick()

		expect(holdBackCompletedDate()).toBe(true)
	})

	it('saves a date the browser completed to what was typed', async () => {
		const { date, input } = mountField(parseIsoDate('2001-11-22'))
		await typeLoneDigit(input, '3')

		input.blur()
		report(input, '2001-11-03', false)
		await nextTick()

		expect(date.value === null ? null : toIsoDate(date.value)).toBe('2001-11-03')
		expect(holdBackCompletedDate()).toBe(false)
	})

	it('forgets a completed date at the next press of the pointer', async () => {
		const { input } = mountField(parseIsoDate('2001-11-02'))
		await typeLoneDigit(input, '0')
		input.blur()
		report(input, '2001-01-02', false)
		await nextTick()

		document.dispatchEvent(new Event('pointerdown'))

		expect(holdBackCompletedDate()).toBe(false)
	})
})

describe('endDateTyping', () => {
	it('takes the focus off a date field, so the browser reports a digit it waits for, and gives it back', () => {
		const { input } = mountField(parseIsoDate('2001-11-22'))
		input.focus()
		let blurred = false
		input.addEventListener('blur', () => {
			blurred = true
		})

		endDateTyping()

		expect(blurred).toBe(true)
		expect(document.activeElement).toBe(input)
	})

	it('leaves the focus in other fields', () => {
		const text = document.createElement('input')
		document.body.append(text)
		text.focus()

		endDateTyping()

		expect(document.activeElement).toBe(text)
		text.remove()
	})
})
