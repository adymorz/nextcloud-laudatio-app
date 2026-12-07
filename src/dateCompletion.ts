/**
 * SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/*
 * Chromium turns a lone 0 in the month or day into 01 as the date field loses
 * focus, a digit the user didn't type. When the click on Save or Enter takes
 * the focus, it would save a date the user hasn't seen: DateField notes it
 * here, and the dialog lets the field explain instead of saving. A lone 1 to 3
 * is completed to what was typed and saves at once.
 */

let showCompleted: (() => void) | null = null

/**
 * Ends the typing in a focused date field, to call first when saving. Firefox
 * waits for a second digit after a 1 in the month or a 1 to 3 in the day and
 * only reports the date when the field loses focus: Enter would save the date
 * before. Chromium completes a lone 0 here, which holdBackCompletedDate()
 * then shows. The form needs novalidate, or the browser refuses Enter before
 * the save handler runs, as the field is still incomplete.
 *
 * The focus goes back to the field, e.g. to correct a date the server refuses.
 */
export function endDateTyping(): void {
	const active = document.activeElement
	if (active instanceof HTMLInputElement && active.type === 'date') {
		active.blur()
		active.focus()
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
 * of the pointer or key that took the focus, e.g. Enter, has passed the
 * document by now, so only the next one forgets it.
 *
 * @param show Shows the completed date and why it wasn't saved
 */
export function noteCompletedOnBlur(show: () => void): void {
	showCompleted = show
	document.addEventListener('pointerdown', forget, { capture: true, once: true })
	document.addEventListener('keydown', forget, { capture: true, once: true })
}

/**
 * Shows a date the browser completed with the current click or Enter, if any.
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
