/**
 * SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Saves text as a file through the browser's download.
 *
 * @param content Content of the file
 * @param type MIME type, e.g. text/csv;charset=utf-8
 * @param fileName Suggested name of the file
 */
export function downloadFile(content: string, type: string, fileName: string): void {
	const url = URL.createObjectURL(new Blob([content], { type }))
	const link = document.createElement('a')
	link.href = url
	link.download = fileName
	link.click()
	URL.revokeObjectURL(url)
}
