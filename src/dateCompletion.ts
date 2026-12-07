/**
 * SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/*
 * Chromium completes a partly typed date as the field loses focus, e.g. a lone
 * 0 in the month to 01. When the click on Save takes the focus, that click
 * would save a date the user hasn't seen: DateField notes the field here, and
 * the dialog shows the field instead of saving.
 */

let completedField: HTMLInputElement | null = null

/**
 * Forgets the field: the user pressed a key or the pointer again, after the
 * completed date was shown.
 */
function forget(): void {
	completedField = null
}

/**
 * Remembers a date field that the browser completed as it lost focus. The
 * press of the pointer or key that took the focus is over by now, so the next
 * one is a new action.
 *
 * @param field Input element of the date field
 */
export function noteCompletedOnBlur(field: HTMLInputElement): void {
	completedField = field
	document.addEventListener('pointerdown', forget, { capture: true, once: true })
	document.addEventListener('keydown', forget, { capture: true, once: true })
}

/**
 * @return The date field the browser completed with the current click, if
 * any; it is forgotten with this call
 */
export function takeCompletedOnBlur(): HTMLInputElement | null {
	const field = completedField
	completedField = null
	return field
}
