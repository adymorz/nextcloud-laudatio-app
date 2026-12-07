/**
 * SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Saves text or bytes as a file through the browser's download.
 *
 * @param content Content of the file
 * @param type MIME type, e.g. application/json
 * @param fileName Suggested name of the file
 */
export function downloadFile(content: BlobPart, type: string, fileName: string): void {
	const url = URL.createObjectURL(new Blob([content], { type }))
	const link = document.createElement('a')
	link.href = url
	link.download = fileName
	link.click()
	URL.revokeObjectURL(url)
}

/**
 * @param base64 Bytes encoded as base64, e.g. a file sent by the server
 */
export function decodeBase64(base64: string): Uint8Array<ArrayBuffer> {
	return Uint8Array.from(atob(base64), (char) => char.charCodeAt(0))
}
