/**
 * SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { getCanonicalLocale, n, t } from '@nextcloud/l10n'

/**
 * Calendar dates are exchanged as YYYY-MM-DD and shown in the local timezone.
 *
 * @param value Date as YYYY-MM-DD
 */
export function parseIsoDate(value: string): Date {
	const [year, month, day] = value.split('-').map(Number)
	// Not new Date(year, …), which takes the years 0 to 99 as 1900 to 1999
	const date = new Date(2000, 0, 1)
	date.setFullYear(year!, month! - 1, day!)
	return date
}

/**
 * @param date Date of a date field, invalid while it is partly typed
 * @return Whether it holds a complete date
 */
export function isCompleteDate(date: Date | null): date is Date {
	return date !== null && !Number.isNaN(date.getTime())
}

/**
 * @param date Local date
 */
export function toIsoDate(date: Date): string {
	const pad = (value: number, length = 2) => String(value).padStart(length, '0')
	// The year too, while it is typed in a date field it can have fewer digits
	return `${pad(date.getFullYear(), 4)}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
}

/**
 * @param value Date as YYYY-MM-DD
 */
export function formatDate(value: string): string {
	return new Intl.DateTimeFormat(getCanonicalLocale(), { dateStyle: 'long' }).format(parseIsoDate(value))
}

/**
 * @param timestamp Unix timestamp in seconds
 */
export function formatDateTime(timestamp: number): string {
	return new Intl.DateTimeFormat(getCanonicalLocale(), { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(timestamp * 1000))
}

/**
 * Whole days from today until the date (negative for past dates).
 *
 * @param value Date as YYYY-MM-DD
 */
export function daysUntil(value: string): number {
	const today = new Date()
	today.setHours(0, 0, 0, 0)
	return Math.round((parseIsoDate(value).getTime() - today.getTime()) / 86400000)
}

/**
 * E.g. "today", "tomorrow" or "in 5 days".
 *
 * @param value Date as YYYY-MM-DD
 */
export function relativeDay(value: string): string {
	const days = daysUntil(value)
	if (days === 0) {
		return t('laudatio', 'today')
	}
	if (days === 1) {
		return t('laudatio', 'tomorrow')
	}
	if (days > 1) {
		return n('laudatio', 'in %n day', 'in %n days', days)
	}
	return n('laudatio', '%n day ago', '%n days ago', -days)
}

/**
 * Age in full years today.
 *
 * @param dateOfBirth Date as YYYY-MM-DD
 */
export function age(dateOfBirth: string): number {
	const birth = parseIsoDate(dateOfBirth)
	const today = new Date()
	let years = today.getFullYear() - birth.getFullYear()
	// A birthday on February 29 is celebrated on February 28 in common years, like on the server
	const birthDay = birth.getMonth() === 1 && birth.getDate() === 29 && !isLeapYear(today.getFullYear()) ? 28 : birth.getDate()
	if (today.getMonth() < birth.getMonth() || (today.getMonth() === birth.getMonth() && today.getDate() < birthDay)) {
		years--
	}
	return years
}

/**
 * @param year Full year
 */
function isLeapYear(year: number): boolean {
	return (year % 4 === 0 && year % 100 !== 0) || year % 400 === 0
}
