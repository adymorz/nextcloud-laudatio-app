<!--
  - SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { AuditEntry } from '../types'

import { n, t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import { onMounted, ref, watch } from 'vue'
import { api, errorMessage } from '../api'
import LoadError from '../components/LoadError.vue'
import { formatDateTime } from '../dates'
import { PLAIN } from '../l10n'
import { showErrorText } from '../toast'

const PAGE_SIZE = 50

const entries = ref<AuditEntry[]>([])
const total = ref(0)
const loading = ref(false)
const loadError = ref<string | null>(null)
// An address export writes one entry for the export, always shown, and one per person, hidden unless asked for
const showAddressExports = ref(false)
// Only the response to the latest request is shown
let latestRequest = 0

const actions: Record<string, string> = {
	create: t('laudatio', 'created'),
	update: t('laudatio', 'changed'),
	delete: t('laudatio', 'deleted'),
	export: t('laudatio', 'exported'),
}

const entityTypes: Record<string, string> = {
	person: t('laudatio', 'Person'),
	slice: t('laudatio', 'Term'),
	group: t('laudatio', 'Group'),
	function: t('laudatio', 'Function'),
	data: t('laudatio', 'All data'),
}

// The server records the database names of the changed fields
const fieldLabels: Record<string, string> = {
	first_name: t('laudatio', 'First name'),
	last_name: t('laudatio', 'Last name'),
	date_of_birth: t('laudatio', 'Date of birth'),
	notes: t('laudatio', 'Notes'),
	street: t('laudatio', 'Street'),
	street_number: t('laudatio', 'House number'),
	postal_code: t('laudatio', 'Postal code'),
	city: t('laudatio', 'City'),
	country: t('laudatio', 'Country'),
	mobile_phone: t('laudatio', 'Mobile phone'),
	other_phone: t('laudatio', 'Additional phone number'),
	email: t('laudatio', 'Email'),
	person_id: t('laudatio', 'Person'),
	function_id: t('laudatio', 'Function'),
	start_date: t('laudatio', 'Start date'),
	end_date: t('laudatio', 'End date'),
	start_date_source: t('laudatio', 'Source of start date'),
	end_date_source: t('laudatio', 'Source of end date'),
	name: t('laudatio', 'Name'),
	responsible_uid: t('laudatio', 'Responsible person'),
	interested: t('laudatio', 'Interested persons'),
	jubilee_years: t('laudatio', 'Anniversary years'),
	group_id: t('laudatio', 'Group'),
	yearly_gift: t('laudatio', 'One gift per year'),
}

/**
 * @param entry An entry of the log
 * @return What the entry is about, without the name of the object
 */
function objectType(entry: AuditEntry): string {
	if (entry.entityType === 'addresses') {
		// The entity ID of an address export is the number of exported persons
		return n('laudatio', 'Addresses of %n person', 'Addresses of %n persons', entry.entityId)
	}
	return entityTypes[entry.entityType] ?? entry.entityType
}

/**
 * @param entry An entry of the log
 */
function hasObject(entry: AuditEntry): boolean {
	return entry.entityType !== 'data' && entry.entityType !== 'addresses'
}

/**
 * @param fields Database names of the changed fields
 */
function fieldList(fields: string[]): string {
	return fields.map((field) => fieldLabels[field] ?? field).join(', ')
}

/**
 * Loads the next page of entries.
 */
async function loadMore() {
	const request = ++latestRequest
	loading.value = true
	loadError.value = null
	try {
		const page = await api.audit(PAGE_SIZE, entries.value.length, showAddressExports.value)
		if (request === latestRequest) {
			entries.value = [...entries.value, ...page.entries]
			total.value = page.total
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

onMounted(loadMore)
watch(showAddressExports, () => {
	entries.value = []
	total.value = 0
	loadMore()
})
</script>

<template>
	<div class="view">
		<h2>{{ t('laudatio', 'Audit log') }}</h2>
		<p class="muted">
			{{ t('laudatio', 'Who created, changed or deleted persons, groups, functions and terms, and who exported them. Only the names of changed fields are recorded, not their values, and the reason given for an address export.') }}
		</p>
		<NcCheckboxRadioSwitch v-model="showAddressExports" type="switch">
			{{ t('laudatio', 'Show each exported person') }}
		</NcCheckboxRadioSwitch>

		<table v-if="entries.length > 0" class="audit">
			<thead>
				<tr>
					<th>{{ t('laudatio', 'Time') }}</th>
					<th>{{ t('laudatio', 'User') }}</th>
					<th>{{ t('laudatio', 'Action') }}</th>
					<th>{{ t('laudatio', 'Object') }}</th>
					<th>{{ t('laudatio', 'Fields') }}</th>
				</tr>
			</thead>
			<!-- One body per entry, so an entry and its reason are highlighted together -->
			<tbody v-for="entry in entries" :key="entry.id">
				<tr :class="{ 'audit__row--reason': entry.reason }">
					<td class="audit__time">
						{{ formatDateTime(entry.createdAt) }}
					</td>
					<td>{{ entry.actor?.displayName ?? t('laudatio', 'System') }}</td>
					<td>{{ actions[entry.action] ?? entry.action }}</td>
					<td class="audit__object">
						{{ objectType(entry) }}
						<span v-if="entry.entityLabel">{{ entry.entityLabel }}</span>
						<span v-else-if="hasObject(entry)" class="muted">{{ t('laudatio', '(deleted, ID {id})', { id: entry.entityId }) }}</span>
					</td>
					<td class="audit__fields muted" :data-label="t('laudatio', 'Fields')">
						{{ fieldList(entry.changedFields) }}
					</td>
				</tr>
				<!-- The reason of an address export spans the object and the fields -->
				<tr v-if="entry.reason" class="audit__reason-row">
					<td colspan="3" />
					<td colspan="2">
						<div class="audit__reason muted">
							{{ t('laudatio', 'Reason: {reason}', { reason: entry.reason }, PLAIN) }}
						</div>
					</td>
				</tr>
			</tbody>
		</table>
		<LoadError v-else-if="loadError !== null" :message="loadError" @retry="loadMore" />
		<p v-else-if="!loading" class="muted">
			{{ t('laudatio', 'No entries yet.') }}
		</p>

		<NcLoadingIcon v-if="loading" :size="32" />
		<NcButton v-else-if="entries.length < total" class="audit__more" @click="loadMore">
			{{ t('laudatio', 'Show more') }}
		</NcButton>
	</div>
</template>

<style scoped>
.view {
	padding: calc(var(--default-grid-baseline) * 4);
	padding-inline-start: calc(var(--default-clickable-area) + var(--default-grid-baseline) * 4);
	max-width: 1100px;
}

.audit {
	width: 100%;
	margin-block: calc(var(--default-grid-baseline) * 4);
	border-collapse: collapse;
}

.audit th {
	text-align: start;
	color: var(--color-text-maxcontrast);
	font-weight: normal;
}

/* Nextcloud sets nowrap on tables: long field lists and reasons wrap, so
   the log stays within the window */
.audit th,
.audit td {
	padding: calc(var(--default-grid-baseline) * 2);
	border-block-end: 1px solid var(--color-border);
	white-space: normal;
	vertical-align: top;
}

.audit td.audit__time {
	white-space: nowrap;
}

/* The row with the reason continues the entry above it */
.audit .audit__row--reason td {
	padding-block-end: 0;
	border-block-end: none;
}

/* Nextcloud highlights the row under the pointer: here the whole entry */
.audit tbody:hover tr {
	background-color: var(--color-background-dark);
}

/* Small windows have no room for five columns: each entry becomes a block
   with time, user and action on the first line, then the object, the fields
   and the reason */
@media (max-width: 800px) {
	.audit,
	.audit tbody,
	.audit tr {
		display: block;
	}

	/* Hidden, but still read out */
	.audit thead {
		position: absolute;
		width: 1px;
		height: 1px;
		overflow: hidden;
		clip-path: inset(50%);
	}

	.audit tr {
		padding-block: calc(var(--default-grid-baseline) * 2);
		border-block-end: 1px solid var(--color-border);
	}

	.audit td {
		display: inline-block;
		margin-inline-end: calc(var(--default-grid-baseline) * 2);
		padding: 0;
		border: none;
	}

	.audit td.audit__object,
	.audit td.audit__fields {
		display: block;
		margin-inline-end: 0;
	}

	.audit td.audit__fields:not(:empty)::before {
		content: attr(data-label) ': ';
	}

	.audit tr.audit__row--reason {
		padding-block-end: 0;
		border-block-end: none;
	}

	.audit tr.audit__reason-row {
		padding-block-start: 0;
	}

	.audit .audit__reason-row td {
		display: block;
		margin-inline-end: 0;
	}

	.audit .audit__reason-row td:first-child {
		display: none;
	}
}

.muted {
	color: var(--color-text-maxcontrast);
}

/* Free text of the manager, also words longer than the row. It takes the
   width of the object and fields columns instead of widening them, so a long
   reason leaves the columns of all rows as they are. */
.audit__reason {
	contain: inline-size;
	overflow-wrap: anywhere;
}

.audit__more {
	margin-block: calc(var(--default-grid-baseline) * 4);
}
</style>
