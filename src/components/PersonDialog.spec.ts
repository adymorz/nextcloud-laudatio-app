/**
 * SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PersonDetail } from '../types'

import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { api } from '../api'
import PersonDialog from './PersonDialog.vue'

vi.mock('../api', () => ({
	api: { createPerson: vi.fn() },
	errorMessage: String,
}))
vi.mock('../toast', () => ({ showErrorText: vi.fn() }))

// NcDialog shows its content in a modal: here only the form and the buttons
const DialogStub = defineComponent({
	setup: (_, { slots }) => () => h('div', [slots.default?.(), slots.actions?.()]),
})

describe('PersonDialog', () => {
	it('creates the person once when Enter is pressed twice', async () => {
		// The server answers when the test says so
		let answer: ((person: PersonDetail) => void) | undefined
		vi.mocked(api.createPerson).mockImplementation(() => new Promise((resolve) => {
			answer = resolve
		}))
		const wrapper = mount(PersonDialog, {
			props: { open: true, person: null },
			global: { stubs: { NcDialog: DialogStub } },
			attachTo: document.body,
		})
		const [firstName, lastName] = wrapper.findAll('input')
		await firstName!.setValue('Ada')
		await lastName!.setValue('Lovelace')

		// Each Enter submits the form through its hidden submit button, also
		// while the first request runs
		await wrapper.get('form').trigger('submit')
		await wrapper.get('form').trigger('submit')
		expect(api.createPerson).toHaveBeenCalledTimes(1)

		answer?.({ id: 1, firstName: 'Ada', lastName: 'Lovelace' } as PersonDetail)
		await flushPromises()
		expect(wrapper.emitted('saved')).toHaveLength(1)
		wrapper.unmount()
	})
})
