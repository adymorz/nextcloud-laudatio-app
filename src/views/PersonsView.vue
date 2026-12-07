<!--
  - SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Person, PersonDetail, Slice } from '../types'

import { mdiAccountMultiple, mdiDownload, mdiMagnify, mdiPlus } from '@mdi/js'
import { n, t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { api, errorMessage } from '../api'
import AddressExportDialog from '../components/AddressExportDialog.vue'
import DateField from '../components/DateField.vue'
import LoadError from '../components/LoadError.vue'
import PersonDialog from '../components/PersonDialog.vue'
import { formatDate, isCompleteDate, toIsoDate } from '../dates'
import { decodeBase64, downloadFile } from '../download'
import { PLAIN } from '../l10n'
import { me } from '../store'
import { showErrorText } from '../toast'

/** Days as YYYY-MM-DD, the same day twice for a single day */
interface Period {
	from: string
	to: string
}

/** An address export waiting for its reason */
interface ExportRequest {
	persons: Person[]
	period: Period | null
	query: string
	/** Persons without street, postal code or city */
	incomplete: number
}

// The server accepts these years; others also appear while a year is typed
const MIN_YEAR = 1900
const MAX_YEAR = 2200
// Typing a year in a date field gives 0002, 0020, 0202 and then 2025
const COMPLETE_YEAR = 1000
// Longest part of the search in the name of an exported file
const FILE_NAME_SEARCH_LENGTH = 40
// Milliseconds after the last change of a date before the list is loaded
const RELOAD_DELAY = 300
const XLSX_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'

const router = useRouter()
const persons = ref<Person[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)
const search = ref('')
// Persons active on activeFrom, or on at least one day until activeTo
const activeFrom = ref<Date | null>(null)
const activeTo = ref<Date | null>(null)
// The date field with the cursor, whose year may still be typed
const focusedField = ref<'from' | 'to' | null>(null)
// The period of the loaded list, null for all persons, undefined while no list is loaded
const loadedPeriod = ref<Period | null | undefined>(undefined)
const exporting = ref(false)
// The list, period and search when the export was asked for, exported once a reason is given
const exportRequest = ref<ExportRequest | null>(null)
const exportDialogOpen = ref(false)
const dialogOpen = ref(false)
// Only the response to the latest request is shown
let latestRequest = 0
let reloadTimer: ReturnType<typeof setTimeout> | undefined

/**
 * @param date Date of a date field
 * @return The date as YYYY-MM-DD, null if there is none or its year is out of range
 */
function plausibleDate(date: Date | null): string | null {
	if (!isCompleteDate(date)) {
		return null
	}
	const year = date.getFullYear()
	return year >= MIN_YEAR && year <= MAX_YEAR ? toIsoDate(date) : null
}

/**
 * @param field A date field
 * @param date Its date
 * @return Whether it is still being typed, so it is not wrong yet: a part is
 *   missing, e.g. while a date is typed over another one, or the year is short
 */
function beingTyped(field: 'from' | 'to', date: Date | null): boolean {
	return focusedField.value === field && date !== null && (!isCompleteDate(date) || date.getFullYear() < COMPLETE_YEAR)
}

const fromDate = computed(() => plausibleDate(activeFrom.value))
const toDate = computed(() => plausibleDate(activeTo.value))

const fromValid = computed(() => activeFrom.value === null || fromDate.value !== null)
// The end only counts together with a start
const toInRange = computed(() => activeFrom.value === null || activeTo.value === null || toDate.value !== null)
const toInOrder = computed(() => fromDate.value === null || toDate.value === null || toDate.value >= fromDate.value)

const fromError = computed(() => fromValid.value || beingTyped('from', activeFrom.value)
	? ''
	: t('laudatio', 'Enter a date between 1900 and 2200.'))

const toError = computed(() => {
	if (!toInRange.value && !beingTyped('to', activeTo.value)) {
		return t('laudatio', 'Enter a date between 1900 and 2200.')
	}
	if (!toInOrder.value) {
		return t('laudatio', 'The end must not be before the start.')
	}
	return ''
})

// The period the date fields describe, undefined while one of them is incomplete or invalid
const period = computed<Period | null | undefined>(() => {
	if (!fromValid.value || !toInRange.value || !toInOrder.value) {
		return undefined
	}
	if (fromDate.value === null) {
		return null
	}
	return { from: fromDate.value, to: toDate.value ?? fromDate.value }
})

/**
 * @param value A period, null for none, undefined for an invalid one
 */
function periodKey(value: Period | null | undefined): string | undefined {
	if (value === undefined) {
		return undefined
	}
	return value === null ? '' : `${value.from}/${value.to}`
}

/**
 * The functions shown for a person and searched: those in the period of the
 * list if it has one, otherwise the current ones.
 *
 * @param person A person of the list
 */
function shownFunctions(person: Person): Slice[] {
	return person.periodFunctions ?? person.currentFunctions
}

/**
 * The dates of a term, as on the page of the person.
 *
 * @param slice A term
 */
function termDates(slice: Slice): string {
	return slice.endDate === null
		? t('laudatio', 'since {date}', { date: formatDate(slice.startDate) }, PLAIN)
		: `${formatDate(slice.startDate)} – ${formatDate(slice.endDate)}`
}

const filtered = computed(() => {
	const query = search.value.trim().toLocaleLowerCase()
	if (query === '') {
		return persons.value
	}
	return persons.value.filter((person) => person.displayName.toLocaleLowerCase().includes(query)
		|| shownFunctions(person).some((slice) => slice.functionName.toLocaleLowerCase().includes(query) || slice.groupName.toLocaleLowerCase().includes(query)))
})

const showDateOfBirth = computed(() => persons.value.some((person) => person.sensitiveVisible))

const functionsHeader = computed(() => {
	const loaded = loadedPeriod.value
	if (!loaded) {
		return t('laudatio', 'Current functions')
	}
	return loaded.from === loaded.to ? t('laudatio', 'Functions on that day') : t('laudatio', 'Functions in the period')
})

// How many persons the list shows and how the dates were understood. Others
// than managers only see the current members of their groups, also with dates.
const summary = computed(() => {
	const count = filtered.value.length
	const loaded = loadedPeriod.value
	if (!loaded) {
		return n('laudatio', '%n person', '%n persons', count)
	}
	if (loaded.from === loaded.to) {
		const day = { date: formatDate(loaded.from) }
		return me.isManager
			? n('laudatio', '%n person with a function on {date}', '%n persons with a function on {date}', count, day, PLAIN)
			: n('laudatio', '%n person with a function on {date}, among the current members of your groups', '%n persons with a function on {date}, among the current members of your groups', count, day, PLAIN)
	}
	const days = { from: formatDate(loaded.from), to: formatDate(loaded.to) }
	return me.isManager
		? n('laudatio', '%n person with a function between {from} and {to}', '%n persons with a function between {from} and {to}', count, days, PLAIN)
		: n('laudatio', '%n person with a function between {from} and {to}, among the current members of your groups', '%n persons with a function between {from} and {to}, among the current members of your groups', count, days, PLAIN)
})

// The export takes the list as shown, so it must be loaded for the dates in the fields
const canExport = computed(() => !loading.value
	&& !exporting.value
	&& loadError.value === null
	&& filtered.value.length > 0
	&& loadedPeriod.value !== undefined
	&& periodKey(period.value) === periodKey(loadedPeriod.value))

/**
 * Loads the visible persons, those active in the period of the date fields
 * if they hold one.
 */
async function load() {
	clearTimeout(reloadTimer)
	const target = period.value
	if (target === undefined) {
		return
	}
	const request = ++latestRequest
	loading.value = true
	loadError.value = null
	try {
		const result = await api.persons(target?.from, target?.to)
		if (request === latestRequest) {
			persons.value = result
			loadedPeriod.value = target
		}
	} catch (error) {
		if (request === latestRequest) {
			// No list, so nothing outdated can be exported
			persons.value = []
			loadedPeriod.value = undefined
			loadError.value = errorMessage(error)
			showErrorText(loadError.value)
		}
	} finally {
		if (request === latestRequest) {
			loading.value = false
		}
	}
}

/**
 * E.g. laudatio-addresses-active-2024-06-01-Treasurer.xlsx
 *
 * @param loaded Period of the exported list
 * @param query Search of the exported list
 */
function exportFileName(loaded: Period | null, query: string): string {
	let name = 'laudatio-addresses-'
	if (loaded === null) {
		name += toIsoDate(new Date())
	} else {
		name += loaded.from === loaded.to ? `active-${loaded.from}` : `active-${loaded.from}-to-${loaded.to}`
	}
	const words = query.replace(/[^\p{L}\p{N}]+/gu, '-').slice(0, FILE_NAME_SEARCH_LENGTH).replace(/^-+|-+$/g, '')
	return `${name}${words === '' ? '' : '-' + words}.xlsx`
}

/**
 * Opens the dialog that asks for the reason, for the list as shown now.
 */
function requestExport() {
	const loaded = loadedPeriod.value
	if (!canExport.value || loaded === undefined) {
		return
	}
	const list = filtered.value
	exportRequest.value = {
		persons: list,
		period: loaded,
		query: search.value,
		// A letter needs at least these; house number and country are optional
		incomplete: list.filter((person) => !person.street || !person.postalCode || !person.city).length,
	}
	exportDialogOpen.value = true
}

/**
 * Downloads the names and postal addresses of the requested persons as an
 * Excel file. On an error the dialog stays open with the reason.
 *
 * @param reason Why the addresses are exported, recorded in the audit log
 */
async function exportAddresses(reason: string) {
	const request = exportRequest.value
	if (request === null) {
		return
	}
	exporting.value = true
	try {
		const { file } = await api.exportAddresses(request.persons.map((person) => person.id), reason)
		downloadFile(decodeBase64(file), XLSX_TYPE, exportFileName(request.period, request.query))
		exportDialogOpen.value = false
	} catch (error) {
		showErrorText(errorMessage(error))
	} finally {
		exporting.value = false
	}
}

/**
 * Removes the period, the list shows all persons again.
 */
function clearDates() {
	activeFrom.value = null
	activeTo.value = null
}

/**
 * @param person The new person
 */
function onCreated(person: PersonDetail) {
	router.push({ name: 'person', params: { id: person.id } })
}

onMounted(load)
onBeforeUnmount(() => clearTimeout(reloadTimer))
// An end without a start is ignored, so it goes with the start. The date field
// only gives null when it is completely empty, a partly typed date is invalid.
watch(activeFrom, (value) => {
	if (value === null) {
		activeTo.value = null
	}
})
// Typing a date changes it with every digit: wait a moment, and skip incomplete dates
watch(() => periodKey(period.value), (key) => {
	clearTimeout(reloadTimer)
	if (key === undefined || (key === periodKey(loadedPeriod.value) && !loading.value)) {
		return
	}
	reloadTimer = setTimeout(load, RELOAD_DELAY)
})
</script>

<template>
	<div class="view">
		<div class="view__header">
			<h2>{{ t('laudatio', 'Persons') }}</h2>
			<div v-if="me.isManager" class="view__actions">
				<NcButton
					:disabled="!canExport"
					:title="t('laudatio', 'Names and postal addresses of the persons in the list as an Excel file; every exported person is recorded in the audit log')"
					@click="requestExport">
					<template #icon>
						<NcLoadingIcon v-if="exporting" :size="20" />
						<NcIconSvgWrapper v-else :path="mdiDownload" />
					</template>
					{{ t('laudatio', 'Export addresses') }}
				</NcButton>
				<NcButton variant="primary" @click="dialogOpen = true">
					<template #icon>
						<NcIconSvgWrapper :path="mdiPlus" />
					</template>
					{{ t('laudatio', 'New person') }}
				</NcButton>
			</div>
		</div>

		<div class="view__filters">
			<NcTextField
				v-model="search"
				class="view__search"
				:label="t('laudatio', 'Search by name, function or group')"
				trailing-button-icon="close"
				:show-trailing-button="search !== ''"
				@trailing-button-click="search = ''">
				<template #icon>
					<NcIconSvgWrapper :path="mdiMagnify" />
				</template>
			</NcTextField>
			<DateField
				id="laudatio-persons-active-from"
				v-model="activeFrom"
				class="view__date"
				:error="fromError !== ''"
				:helper-text="fromError"
				:label="t('laudatio', 'Active on or from')"
				@focus="focusedField = 'from'"
				@blur="focusedField = null" />
			<DateField
				id="laudatio-persons-active-to"
				v-model="activeTo"
				class="view__date"
				:min="activeFrom"
				:disabled="activeFrom === null"
				:error="toError !== ''"
				:helper-text="toError"
				:label="t('laudatio', 'Active until')"
				@focus="focusedField = 'to'"
				@blur="focusedField = null" />
			<NcButton
				v-if="activeFrom !== null || activeTo !== null"
				class="view__clear"
				variant="tertiary"
				@click="clearDates">
				{{ t('laudatio', 'Clear dates') }}
			</NcButton>
		</div>

		<NcLoadingIcon v-if="loading" :size="32" />
		<LoadError v-else-if="loadError !== null" :message="loadError" @retry="load" />
		<NcEmptyContent
			v-else-if="persons.length === 0 && loadedPeriod === null"
			:name="t('laudatio', 'No persons yet')"
			:description="me.isManager
				? t('laudatio', 'Add the persons of your organization and assign them their functions.')
				: t('laudatio', 'The persons of your groups appear here.')">
			<template #icon>
				<NcIconSvgWrapper :path="mdiAccountMultiple" />
			</template>
		</NcEmptyContent>
		<template v-else>
			<p class="view__summary muted">
				{{ summary }}
			</p>
			<NcEmptyContent v-if="filtered.length === 0" :name="t('laudatio', 'No persons match your filters')">
				<template #icon>
					<NcIconSvgWrapper :path="mdiMagnify" />
				</template>
			</NcEmptyContent>
			<table v-else class="persons">
				<thead>
					<tr>
						<th>{{ t('laudatio', 'Name') }}</th>
						<th>{{ functionsHeader }}</th>
						<th v-if="showDateOfBirth">
							{{ t('laudatio', 'Date of birth') }}
						</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="person in filtered" :key="person.id">
						<td>
							<RouterLink :to="{ name: 'person', params: { id: person.id } }">
								{{ person.displayName }}
							</RouterLink>
						</td>
						<td>
							<span v-if="shownFunctions(person).length === 0" class="muted">{{ t('laudatio', 'none') }}</span>
							<span v-for="slice in shownFunctions(person)" :key="slice.id" class="function">
								{{ slice.functionName }} <span class="muted">({{ slice.groupName }}){{ loadedPeriod ? ' ' + termDates(slice) : '' }}</span>
							</span>
						</td>
						<td v-if="showDateOfBirth">
							{{ person.dateOfBirth ? formatDate(person.dateOfBirth) : '' }}
						</td>
					</tr>
				</tbody>
			</table>
		</template>

		<PersonDialog v-model:open="dialogOpen" :person="null" @saved="onCreated" />
		<AddressExportDialog
			v-if="exportRequest !== null"
			v-model:open="exportDialogOpen"
			:count="exportRequest.persons.length"
			:incomplete="exportRequest.incomplete"
			:busy="exporting"
			@export="exportAddresses" />
	</div>
</template>

<style scoped>
.view {
	padding: calc(var(--default-grid-baseline) * 4);
	padding-inline-start: calc(var(--default-clickable-area) + var(--default-grid-baseline) * 4);
	max-width: 1100px;
}

.view__header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: calc(var(--default-grid-baseline) * 4);
	margin-block-end: calc(var(--default-grid-baseline) * 4);
}

.view__actions {
	display: flex;
	flex-wrap: wrap;
	gap: calc(var(--default-grid-baseline) * 2);
}

.view__filters {
	display: flex;
	flex-wrap: wrap;
	/* An error below a date field grows downwards, the fields stay in line */
	align-items: flex-start;
	gap: calc(var(--default-grid-baseline) * 2) calc(var(--default-grid-baseline) * 4);
	margin-block-end: calc(var(--default-grid-baseline) * 4);
}

.view__search {
	flex: 1 1 300px;
	max-width: 400px;
}

.view__date {
	flex: 0 1 200px;
}

/* In line with the fields, which leave 6px above them for their label */
.view__clear {
	margin-block-start: 6px;
}

.view__summary {
	margin-block-end: calc(var(--default-grid-baseline) * 2);
}

.persons {
	width: 100%;
	border-collapse: collapse;
}

.persons th {
	text-align: start;
	color: var(--color-text-maxcontrast);
	font-weight: normal;
}

.persons th,
.persons td {
	padding: calc(var(--default-grid-baseline) * 2);
	border-block-end: 1px solid var(--color-border);
	vertical-align: top;
}

.persons a {
	font-weight: bold;
}

.function {
	display: block;
}

.muted {
	color: var(--color-text-maxcontrast);
}
</style>
