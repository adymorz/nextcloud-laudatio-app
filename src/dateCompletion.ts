/**
 * SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/*
 * Chromium turns a lone 0 in the month or day into 01 as the date field loses
 * focus, a digit the user didn't type. When the click on Save takes the focus,
 * that click would save a date the user hasn't seen: DateField notes it here,
 * and the dialog lets the field explain instead of saving. A lone 1 to 3 is
 * completed to what was typed and saves with the same click.
 */

let showCompleted: (() => void) | null = null

/**
 * Ends the typing in a focused date field, to call first when saving. Firefox
 * waits for a second digit after a 1 in the month or a 1 to 3 in the day and
 * only reports the date when the field loses focus: Enter would save the date
 * before. Chromium completes a lone 0 here, which holdBackCompletedDate()
 * then shows.
 */
export function endDateTyping(): void {
	const active = document.activeElement
	if (active instanceof HTMLInputElement && active.type === 'date') {
		active.blur()
	}
}

/**
 * Forgets the completion: the user pressed a key or the pointer again, after
 * the completed date was shown.
 */
function forget(): void {
	showCompleted = null
}

/**
 * Remembers a date the browser completed as its field lost focus. The press
 * of the pointer or key that took the focus is over by now, so the next one
 * is a new action.
 *
 * @param show Shows the completed date and why it wasn't saved
 */
export function noteCompletedOnBlur(show: () => void): void {
	showCompleted = show
	document.addEventListener('pointerdown', forget, { capture: true, once: true })
	document.addEventListener('keydown', forget, { capture: true, once: true })
}

/**
 * Shows a date the browser completed with the current click, if any.
 *
 * @return Whether saving is held back for it; the completion is forgotten
 */
export function holdBackCompletedDate(): boolean {
	const show = showCompleted
	showCompleted = null
	if (show === null) {
		return false
	}
	show()
	return true
}
