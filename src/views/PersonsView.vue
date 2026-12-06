<!--
  - SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Person, PersonDetail } from '../types'

import { mdiAccountMultiple, mdiDownload, mdiMagnify, mdiPlus } from '@mdi/js'
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDateTimePickerNative from '@nextcloud/vue/components/NcDateTimePickerNative'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { computed, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { api, errorMessage } from '../api'
import LoadError from '../components/LoadError.vue'
import PersonDialog from '../components/PersonDialog.vue'
import { formatDate, toIsoDate } from '../dates'
import { downloadFile } from '../download'
import { me } from '../store'
import { showErrorText } from '../toast'

const router = useRouter()
const persons = ref<Person[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)
const search = ref('')
// Persons active on activeFrom, or on at least one day until activeTo
const activeFrom = ref<Date | null>(null)
const activeTo = ref<Date | null>(null)
const exporting = ref(false)
const dialogOpen = ref(false)
// Only the response to the latest request is shown
let latestRequest = 0

const filtered = computed(() => {
	const query = search.value.trim().toLocaleLowerCase()
	if (query === '') {
		return persons.value
	}
	return persons.value.filter((person) => person.displayName.toLocaleLowerCase().includes(query)
		|| person.currentFunctions.some((slice) => slice.functionName.toLocaleLowerCase().includes(query) || slice.groupName.toLocaleLowerCase().includes(query)))
})

const showDateOfBirth = computed(() => persons.value.some((person) => person.sensitiveVisible))

/**
 * Loads the visible persons, those active in the period if one is set.
 */
async function load() {
	const request = ++latestRequest
	loading.value = true
	loadError.value = null
	try {
		const from = activeFrom.value === null ? undefined : toIsoDate(activeFrom.value)
		const to = activeFrom.value === null || activeTo.value === null ? undefined : toIsoDate(activeTo.value)
		const result = await api.persons(from, to)
		if (request === latestRequest) {
			persons.value = result
		}
	} catch (error) {
		if (request === latestRequest) {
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
 * Downloads the names and postal addresses of the persons in the list as a
 * CSV file.
 */
async function exportAddresses() {
	exporting.value = true
	try {
		const { csv } = await api.exportAddresses(filtered.value.map((person) => person.id))
		downloadFile(csv, 'text/csv;charset=utf-8', `laudatio-addresses-${toIsoDate(new Date())}.csv`)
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
watch([activeFrom, activeTo], ([from, to]) => {
	// The end of the period only counts together with its start, and not before it
	if (to !== null && (from === null || toIsoDate(to) < toIsoDate(from))) {
		activeTo.value = null
		return
	}
	load()
})
</script>

<template>
	<div class="view">
		<div class="view__header">
			<h2>{{ t('laudatio', 'Persons') }}</h2>
			<div v-if="me.isManager" class="view__actions">
				<NcButton
					:disabled="loading || exporting || filtered.length === 0"
					:title="t('laudatio', 'Names and postal addresses of the persons in the list as a CSV file')"
					@click="exportAddresses">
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
			<NcDateTimePickerNative
				id="laudatio-persons-active-from"
				v-model="activeFrom"
				class="view__date"
				type="date"
				:label="t('laudatio', 'Active on or from')" />
			<NcDateTimePickerNative
				id="laudatio-persons-active-to"
				v-model="activeTo"
				class="view__date"
				type="date"
				:min="activeFrom"
				:disabled="activeFrom === null"
				:label="t('laudatio', 'Active until')" />
			<NcButton v-if="activeFrom !== null" variant="tertiary" @click="clearDates">
				{{ t('laudatio', 'Clear dates') }}
			</NcButton>
		</div>

		<NcLoadingIcon v-if="loading" :size="32" />
		<LoadError v-else-if="loadError !== null" :message="loadError" @retry="load" />
		<NcEmptyContent
			v-else-if="persons.length === 0 && activeFrom === null"
			:name="t('laudatio', 'No persons yet')"
			:description="me.isManager
				? t('laudatio', 'Add the persons of your organization and assign them their functions.')
				: t('laudatio', 'The persons of your groups appear here.')">
			<template #icon>
				<NcIconSvgWrapper :path="mdiAccountMultiple" />
			</template>
		</NcEmptyContent>
		<NcEmptyContent v-else-if="filtered.length === 0" :name="t('laudatio', 'No persons match your filters')">
			<template #icon>
				<NcIconSvgWrapper :path="mdiMagnify" />
			</template>
		</NcEmptyContent>
		<table v-else class="persons">
			<thead>
				<tr>
					<th>{{ t('laudatio', 'Name') }}</th>
					<th>{{ t('laudatio', 'Current functions') }}</th>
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
						<span v-if="person.currentFunctions.length === 0" class="muted">{{ t('laudatio', 'none') }}</span>
						<span v-for="slice in person.currentFunctions" :key="slice.id" class="function">
							{{ slice.functionName }} <span class="muted">({{ slice.groupName }})</span>
						</span>
					</td>
					<td v-if="showDateOfBirth">
						{{ person.dateOfBirth ? formatDate(person.dateOfBirth) : '' }}
					</td>
				</tr>
			</tbody>
		</table>

		<PersonDialog v-model:open="dialogOpen" :person="null" @saved="onCreated" />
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
	align-items: flex-end;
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
