/**
 * SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/*
 * Checks the date fields by keyboard in headless Firefox and Chromium against
 * the DDEV instance: deleting a part of a date keeps the other parts, typing
 * over a date gives the typed date, also with Enter right after one digit
 * typed over a part or into a deleted one, Save and Enter store no date the
 * user hasn't seen, and the focus stays in the field. The unit tests can't
 * show this, as each browser handles partly typed dates its own way. Run it
 * before a release, and above all after updating Vue or @nextcloud/vue.
 *
 * One-time preparation in the web container (not part of the image):
 *   ddev exec sudo apt-get install -y chromium firefox-esr
 *   ddev npm install --no-save puppeteer-core
 *
 * Build the frontend first (`ddev npm run build`). The app needs at least one
 * function, e.g. from `ddev occ laudatio:demo-data`. The check logs in as
 * admin, creates a test person with a term and deletes them at the end.
 *
 * Usage: ddev exec node scripts/date-fields.mjs [firefox|chromium] [base URL]
 */

import puppeteer from 'puppeteer-core'

const launchOptions = {
	firefox: {
		browser: 'firefox',
		executablePath: process.env.FIREFOX ?? '/usr/bin/firefox-esr',
		extraPrefsFirefox: { 'intl.accept_languages': 'en-US', 'intl.locale.requested': 'en-US' },
	},
	chromium: {
		executablePath: process.env.CHROMIUM ?? '/usr/bin/chromium',
		args: ['--no-sandbox', '--disable-dev-shm-usage', '--disable-gpu', '--ignore-certificate-errors', '--lang=en-US'],
	},
}

const args = process.argv.slice(2)
const names = args.filter((arg) => arg in launchOptions)
const base = args.find((arg) => !(arg in launchOptions)) ?? 'https://laudatio.ddev.site'

const COMPLETED_HINT = 'The browser completed the date'
const DOB = 'laudatio-date-of-birth'
const END = 'laudatio-slice-end'
const FROM = 'laudatio-persons-active-from'
const TO = 'laudatio-persons-active-to'

let failures = 0

/**
 * @param {string} name What is checked
 * @param {boolean} ok Whether it holds
 * @param {unknown} actual What was found, printed if it doesn't hold
 */
function check(name, ok, actual) {
	console.log(ok ? `  ✓ ${name}` : `  ✗ ${name}: ${JSON.stringify(actual)}`)
	if (!ok) {
		failures++
	}
}

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms))

/**
 * Checks the date fields in one browser.
 *
 * @param {string} name firefox or chromium
 */
async function run(name) {
	console.log(name)
	const browser = await puppeteer.launch({
		...launchOptions[name],
		headless: true,
		acceptInsecureCerts: true,
		defaultViewport: { width: 1280, height: 900 },
	})
	const page = await browser.newPage()

	/**
	 * Calls the OCS API of the app with the session of the page.
	 *
	 * @param {string} method HTTP method
	 * @param {string} path Path below /api/v1
	 * @param {object} [body] JSON body
	 */
	const api = (method, path, body) => page.evaluate(async (method, path, body) => {
		const response = await fetch(`/ocs/v2.php/apps/laudatio/api/v1${path}`, {
			method,
			headers: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
				'Content-Type': 'application/json',
				requesttoken: document.head.dataset.requesttoken,
			},
			body: body === undefined ? undefined : JSON.stringify(body),
		})
		if (!response.ok) {
			throw new Error(`${method} ${path}: HTTP ${response.status}`)
		}
		return (await response.json()).ocs.data
	}, method, path, body)

	// The dialog may have closed, e.g. when a check fails
	const field = (id) => page.evaluate((id) => {
		const input = document.getElementById(id)
		return input === null ? { missing: true } : { value: input.value, badInput: input.validity.badInput }
	}, id)
	const helperText = (id) => page.$eval(`#${id}`, (input) => input.closest('.input-field').querySelector('.input-field__helper-text-message')?.textContent.trim() ?? '')
	const helperTexts = () => page.$$eval('[role="dialog"] .input-field__helper-text-message', (elements) => elements.map((element) => element.textContent.trim()))
	const dialogOpen = () => page.evaluate(() => !!document.querySelector('[role="dialog"] form'))
	const saveDisabled = () => page.evaluate(() => [...document.querySelectorAll('[role="dialog"] button')].find((button) => button.textContent.trim() === 'Save').disabled)
	const removalWarning = () => page.evaluate(() => !!document.querySelector('[role="dialog"] .notecard'))
	const focused = () => page.evaluate(() => document.activeElement?.id ?? '')

	/**
	 * Clicks the first part of a date field, the month in English.
	 *
	 * @param {string} id ID of the input element
	 */
	async function clickMonth(id) {
		const box = await (await page.$(`#${id}`)).boundingBox()
		await page.mouse.click(box.x + 14, box.y + box.height / 2)
		await sleep(100)
	}

	/**
	 * Clicks a button with the mouse, so the focus moves as for a user.
	 *
	 * @param {string} text Text of the button
	 * @param {string} scope Selector of the element that contains it
	 */
	async function clickButton(text, scope = '') {
		const button = await page.evaluateHandle((text, scope) => [...document.querySelectorAll(`${scope} button`)]
			.find((element) => element.textContent.trim() === text), text, scope)
		await button.asElement().click()
		await sleep(400)
	}

	const dialogClosed = () => page.waitForFunction(() => !document.querySelector('[role="dialog"] form'), { timeout: 2000 }).catch(() => {})

	async function save() {
		await clickButton('Save', '[role="dialog"]')
		await dialogClosed()
	}

	async function submitWithEnter() {
		await page.keyboard.press('Enter')
		await dialogClosed()
	}

	/**
	 * Cancels the dialog if it is open. A failed check may have closed it or
	 * left it open: the next steps still run.
	 */
	async function cancelDialog() {
		if (await dialogOpen()) {
			await clickButton('Cancel', '[role="dialog"]')
		}
	}

	async function editPerson() {
		await cancelDialog()
		await clickButton('Edit', '.view__actions')
		await page.waitForSelector(`#${DOB}`)
		await sleep(400)
	}

	async function editTerm() {
		await cancelDialog()
		await (await page.$('.timeline__actions button')).click()
		await sleep(400)
		await clickButton('Edit', '[role="menu"]')
		await page.waitForSelector(`#${END}`)
		await sleep(400)
	}

	let person = null
	try {
		await page.goto(`${base}/login`, { waitUntil: 'networkidle0' })
		await page.type('#user', 'admin')
		await page.type('#password', 'admin')
		await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.click('button[type="submit"]')])
		await page.goto(`${base}/apps/laudatio/persons`, { waitUntil: 'networkidle0' })

		const functionId = (await api('GET', '/groups')).flatMap((group) => group.functions)[0]?.id
		if (functionId === undefined) {
			throw new Error('The app has no function, create one or run `ddev occ laudatio:demo-data`')
		}
		person = await api('POST', '/persons', { firstName: 'Date', lastName: 'Fields Check', dateOfBirth: '2001-11-02' })
		await api('POST', `/persons/${person.id}/slices`, { functionId, startDate: '2020-01-15', endDate: '2021-12-31' })
		const stored = async () => {
			const detail = await api('GET', `/persons/${person.id}`)
			return { dateOfBirth: detail.dateOfBirth, endDate: detail.slices[0].endDate }
		}

		// 1. Person list
		await clickMonth(FROM)
		await page.keyboard.type('06012024', { delay: 50 })
		await clickMonth(TO)
		await page.keyboard.type('12312024', { delay: 50 })
		await clickMonth(TO)
		await page.keyboard.press('Backspace')
		await page.keyboard.press('Tab')
		await sleep(400)
		const partlyTyped = await field(TO)
		check('list: deleting the month of "Active until" keeps the other parts', partlyTyped.badInput, partlyTyped)
		await page.click('h2')
		await sleep(400)
		const error = await helperText(TO)
		check('list: leaving the incomplete date shows an error', error !== '', error)
		await clickMonth(TO)
		await page.keyboard.type('12')
		await sleep(400)
		const retyped = await field(TO)
		check('list: typing the month again gives the whole date', retyped.value === '2024-12-31', retyped)

		// 2. Person dialog: a part deleted
		await page.goto(`${base}/apps/laudatio/persons/${person.id}`, { waitUntil: 'networkidle0' })
		await editPerson()
		await clickMonth(DOB)
		await page.keyboard.press('Backspace')
		await page.keyboard.press('Tab')
		await sleep(400)
		const partlyTypedBirth = await field(DOB)
		check('person: deleting the month keeps the other parts', partlyTypedBirth.badInput, partlyTypedBirth)
		check('person: no warning about removing the date of birth', !(await removalWarning()), true)
		await save()
		check('person: Save stores nothing', (await dialogOpen()) && (await stored()).dateOfBirth === '2001-11-02', await stored())
		await cancelDialog()

		// 3. Person dialog: typing over the date
		await editPerson()
		await clickMonth(DOB)
		await page.keyboard.type('03151980', { delay: 50 })
		await save()
		check('person: a date typed over the date of birth is stored', (await stored()).dateOfBirth === '1980-03-15', await stored())

		// 4. Person dialog: one digit in an emptied day, then one click on Save
		await editPerson()
		await clickMonth(DOB)
		await page.keyboard.press('Tab')
		await page.keyboard.press('Backspace')
		await page.keyboard.type('3')
		await sleep(200)
		await save()
		check('person: a lone 3 in the day is stored with one click', !(await dialogOpen()) && (await stored()).dateOfBirth === '1980-03-03', await stored())

		// 5. Person dialog: one digit typed over the day, then Enter. Firefox
		// waits for a second digit and reports it only when the field loses focus.
		await editPerson()
		await clickMonth(DOB)
		await page.keyboard.press('Tab')
		await page.keyboard.type('2')
		await sleep(200)
		await submitWithEnter()
		check('person: a 2 typed over the day and Enter store the 2nd', !(await dialogOpen()) && (await stored()).dateOfBirth === '1980-03-02', await stored())

		// 6. Person dialog: the day deleted, one digit, then Enter. Firefox
		// reports the field as incomplete until it loses focus, so the form
		// must not let the browser check it before save().
		await editPerson()
		await clickMonth(DOB)
		await page.keyboard.press('Tab')
		await page.keyboard.press('Backspace')
		await page.keyboard.type('1')
		await sleep(200)
		await submitWithEnter()
		check('person: a 1 typed into the deleted day and Enter store the 1st', !(await dialogOpen()) && (await stored()).dateOfBirth === '1980-03-01', await stored())

		// 7. Person dialog: a lone 0 in the month, keys that don't change the
		// date, then a click on Save
		await editPerson()
		await clickMonth(DOB)
		await page.keyboard.type('0')
		await page.keyboard.press('o')
		await page.keyboard.press('Shift')
		await sleep(200)
		await save()
		const afterKeys = { open: await dialogOpen(), stored: await stored(), field: await field(DOB), helperTexts: await helperTexts() }
		if (name === 'chromium') {
			check('person: a lone 0 followed by o and Shift, completed to 01, is shown, not stored, with the reason',
				afterKeys.open && afterKeys.stored.dateOfBirth === '1980-03-01' && afterKeys.field.value === '1980-01-01'
				&& afterKeys.helperTexts.some((text) => text.startsWith(COMPLETED_HINT)), afterKeys)
		} else {
			check('person: a lone 0 followed by o and Shift is not stored', afterKeys.open && afterKeys.stored.dateOfBirth === '1980-03-01' && afterKeys.field.badInput, afterKeys)
		}
		await cancelDialog()

		// 8. Person dialog: a lone 0 in the month, then Enter
		await editPerson()
		await clickMonth(DOB)
		await page.keyboard.type('0')
		await sleep(200)
		await submitWithEnter()
		const afterEnter = { open: await dialogOpen(), stored: await stored(), field: await field(DOB), helperTexts: await helperTexts(), focus: await focused() }
		if (name === 'chromium') {
			check('person: a lone 0 and Enter, completed to 01, is shown, not stored, with the reason',
				afterEnter.open && afterEnter.stored.dateOfBirth === '1980-03-01' && afterEnter.field.value === '1980-01-01'
				&& afterEnter.helperTexts.some((text) => text.startsWith(COMPLETED_HINT)) && afterEnter.focus === DOB, afterEnter)
			await submitWithEnter()
			check('person: the second Enter stores it', !(await dialogOpen()) && (await stored()).dateOfBirth === '1980-01-01', await stored())
		} else {
			check('person: a lone 0 and Enter is not stored', afterEnter.open && afterEnter.stored.dateOfBirth === '1980-03-01' && afterEnter.field.badInput, afterEnter)
			await cancelDialog()
		}
		const beforeRefused = (await stored()).dateOfBirth

		// 9. Person dialog: a year the server refuses, then Enter
		await editPerson()
		await clickMonth(DOB)
		await page.keyboard.press('Tab')
		await page.keyboard.press('Tab')
		await page.keyboard.type('1850')
		await sleep(200)
		await submitWithEnter()
		await sleep(600)
		const afterRefused = { open: await dialogOpen(), stored: await stored(), focus: await focused() }
		check('person: after Enter, a date the server refuses keeps the focus in the field',
			afterRefused.open && afterRefused.stored.dateOfBirth === beforeRefused && afterRefused.focus === DOB, afterRefused)
		await cancelDialog()

		// 10. Term dialog: a part of the end date deleted, then typed again
		await editTerm()
		await clickMonth(END)
		await page.keyboard.press('Backspace')
		await page.keyboard.press('Tab')
		await sleep(400)
		const partlyTypedEnd = await field(END)
		check('term: deleting the month of the end date keeps the other parts', partlyTypedEnd.badInput, partlyTypedEnd)
		check('term: Save is disabled', await saveDisabled(), false)
		await clickMonth(END)
		await page.keyboard.type('10')
		await sleep(200)
		await save()
		check('term: the month typed again is stored', (await stored()).endDate === '2021-10-31', await stored())

		// 11. Term dialog: the end month deleted, one digit, then Enter
		await editTerm()
		await clickMonth(END)
		await page.keyboard.press('Backspace')
		await page.keyboard.type('1')
		await sleep(200)
		await submitWithEnter()
		check('term: a 1 typed into the deleted end month and Enter store January', !(await dialogOpen()) && (await stored()).endDate === '2021-01-31', await stored())

		// 12. Term dialog: a lone 0 in the end day, and Enter pressed before the
		// 0 is released, as in fast typing
		await editTerm()
		await clickMonth(END)
		await page.keyboard.press('Tab')
		await page.keyboard.down('0')
		await page.keyboard.press('Enter')
		await page.keyboard.up('0')
		await dialogClosed()
		const afterFastEnter = { open: await dialogOpen(), stored: await stored(), field: await field(END), helperTexts: await helperTexts() }
		if (name === 'chromium') {
			check('term: a lone 0 and Enter before the 0 is released, completed to 01, is shown, not stored, with the reason',
				afterFastEnter.open && afterFastEnter.stored.endDate === '2021-01-31' && afterFastEnter.field.value === '2021-01-01'
				&& afterFastEnter.helperTexts.some((text) => text.startsWith(COMPLETED_HINT)), afterFastEnter)
		} else {
			check('term: a lone 0 and Enter before the 0 is released are not stored', afterFastEnter.open && afterFastEnter.stored.endDate === '2021-01-31' && afterFastEnter.field.badInput, afterFastEnter)
		}
		await cancelDialog()

		// 13. Term dialog: a lone 0 in the end day, then a click on Save
		await editTerm()
		await clickMonth(END)
		await page.keyboard.press('Tab')
		await page.keyboard.type('0')
		await sleep(200)
		await save()
		const afterFirstClick = { open: await dialogOpen(), stored: await stored(), field: await field(END), helperTexts: await helperTexts() }
		if (name === 'chromium') {
			// Chromium makes 01 of the 0
			check('term: a lone 0 in the day, completed to 01, is shown, not stored, with the reason',
				afterFirstClick.open && afterFirstClick.stored.endDate === '2021-01-31' && afterFirstClick.field.value === '2021-01-01'
				&& afterFirstClick.helperTexts.some((text) => text.startsWith(COMPLETED_HINT)), afterFirstClick)
			await save()
			check('term: the second click stores it', !(await dialogOpen()) && (await stored()).endDate === '2021-01-01', await stored())
		} else {
			// Firefox reports the 0 as an invalid date
			check('term: a lone 0 in the day is not stored', afterFirstClick.open && afterFirstClick.stored.endDate === '2021-01-31' && afterFirstClick.field.badInput, afterFirstClick)
		}
	} catch (error) {
		console.log(`  ✗ ${error.message}`)
		failures++
	} finally {
		if (person !== null) {
			await api('DELETE', `/persons/${person.id}`).catch((error) => console.log(`  Could not delete the test person ${person.id}: ${error.message}`))
		}
		await browser.close()
	}
}

for (const name of names.length > 0 ? names : Object.keys(launchOptions)) {
	await run(name)
}
console.log(failures === 0 ? 'All checks passed' : `${failures} check(s) failed`)
process.exitCode = failures === 0 ? 0 : 1
