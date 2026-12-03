<template>
  <NcAppContent :page-heading="t('ticky_crm', 'nav_time_entries')">
    <TickyHeader :title="t('ticky_crm', 'nav_time_entries')">
      <template #actions>
        <div class="time-actions">
          <NcButton :disabled="loading || loadFailed || !filteredEntries.length" @click="printOverview">
            <template #icon>
              <IconPrinter :size="20" />
            </template>
            {{ t('ticky_crm', 'time_print') }}
          </NcButton>
          <NcButton v-if="transferActions.has_export_target" @click="openExport">
            <template #icon>
              <IconUpload :size="20" />
            </template>
            {{ t('ticky_crm', 'transfer_send_title') }}
          </NcButton>
          <NcButton v-if="transferActions.has_pending_imports" @click="showImportQueue = true">
            <template #icon>
              <IconInboxArrowDown :size="20" />
            </template>
            {{ t('ticky_crm', 'transfer_pending_title') }}
          </NcButton>
          <NcButton
            v-if="!timer"
            variant="success"
            :disabled="loading || saving || creating || loadFailed"
            @click="startTimer"
          >
            <template #icon>
              <IconPlay :size="20" />
            </template>
            {{ t('ticky_crm', 'time_timer_start') }}
          </NcButton>
          <NcButton
            v-else
            :variant="timer.stopped_at ? 'secondary' : 'error'"
            :disabled="loading || saving || creating || elapsed < 1"
            @click="finishTimer"
          >
            <template #icon>
              <IconStop :size="20" />
            </template>
            {{ t('ticky_crm', timer.stopped_at ? 'time_timer_finish' : 'time_timer_stop') }}
            <span class="timer-duration">· {{ formatTimerDuration(elapsed) }}</span>
          </NcButton>
          <NcButton variant="primary" :disabled="loading || saving || loadFailed" @click="startCreate">
            <template #icon>
              <IconPlus :size="20" />
            </template>
            {{ t('ticky_crm', 'time_add') }}
          </NcButton>
        </div>
      </template>
    </TickyHeader>
    <div class="time-filter-group">
      <div class="time-filters">
        <label>
          {{ t('ticky_crm', 'time_filter_from') }}
          <input v-model="filters.from" type="date">
        </label>
        <label>
          {{ t('ticky_crm', 'time_filter_to') }}
          <input v-model="filters.to" type="date">
        </label>
        <label>
          {{ t('ticky_crm', 'nav_clients') }}
          <select v-model="filters.client">
            <option value="">{{ t('ticky_crm', 'time_filter_all') }}</option>
            <option v-for="[uuid, name] in filterClients" :key="uuid" :value="uuid">{{ name }}</option>
          </select>
        </label>
        <label>
          {{ t('ticky_crm', 'time_project') }}
          <select v-model="filters.project">
            <option value="">{{ t('ticky_crm', 'time_filter_all') }}</option>
            <option v-for="project in projectOptions" :key="project.id" :value="project.id">{{ project.label }}</option>
          </select>
        </label>
        <label>
          {{ t('ticky_crm', 'time_user') }}
          <select v-model="filters.person">
            <option value="">{{ t('ticky_crm', 'time_filter_all') }}</option>
            <option v-for="[id, name] in filterPeople" :key="id" :value="id">{{ name }}</option>
          </select>
        </label>
      </div>
      <p v-if="!loading && !loadFailed">
        <strong>{{ t('ticky_crm', 'time_filtered_total', { duration: formatDuration(filteredSeconds) }) }}</strong>
      </p>
      <p v-if="timerError" role="alert">
        {{ timerError }}
      </p>
      <p v-if="printError" role="alert">
        {{ t('ticky_crm', 'time_print_error') }}
      </p>
    </div>
    <div v-if="loadFailed" class="time-message" role="alert">
      <p>{{ t('ticky_crm', 'time_load_error') }}</p>
      <NcButton :disabled="loading" @click="load">
        {{ t('ticky_crm', 'time_retry') }}
      </NcButton>
    </div>
    <p v-else-if="loading" class="time-message" role="status">
      {{ t('ticky_crm', 'time_loading') }}
    </p>
    <p v-else-if="!filteredEntries.length" class="time-message">
      {{ t('ticky_crm', entries.length ? 'time_filter_empty' : 'time_overview_empty') }}
    </p>
    <TickyTable
      v-if="filteredEntries.length"
      :value="filteredEntries"
      :row-class="timeRowClass"
      @row-click="openEntry"
    >
      <TickyColumn sortable field="started_at" :header="t('ticky_crm', 'time_start')" />
      <template #started_at="{ data }">
        <button type="button" class="time-row-button">
          {{ data.started_at ? formatInstant(data.started_at, data.time_zone) : formatDate(data.work_date) }}
        </button>
      </template>
      <TickyColumn sortable field="ended_at" :header="t('ticky_crm', 'time_end')" />
      <template #ended_at="{ data }">
        {{ data.ended_at ? formatInstant(data.ended_at, data.time_zone) : openStatus(data) }}
      </template>
      <TickyColumn sortable field="activity_type_name" :header="t('ticky_crm', 'time_category')" />
      <TickyColumn
        sortable
        field="client_name"
        :header="t('ticky_crm', 'nav_clients')"
        max-width="240px"
      />
      <TickyColumn
        sortable
        field="project_name"
        :header="t('ticky_crm', 'time_project')"
        max-width="240px"
      />
      <TickyColumn sortable field="duration" :header="t('ticky_crm', 'time_duration_label')" />
      <template #duration="{ data }">
        {{ data.duration === null ? '–' : formatDuration(data.duration) }}
      </template>
      <TickyColumn field="description" :header="t('ticky_crm', 'time_description')" max-width="300px" />
      <TickyColumn sortable field="person_name" :header="t('ticky_crm', 'time_user')" />
    </TickyTable>
    <div v-if="preparingPrint" hidden>
      <article ref="printReport">
        <header>
          <h1>{{ t('ticky_crm', 'nav_time_entries') }}</h1>
          <dl v-if="printFilters.length">
            <div v-for="[label, value] in printFilters" :key="label">
              <dt>{{ label }}</dt>
              <dd>{{ value }}</dd>
            </div>
          </dl>
          <p><strong>{{ t('ticky_crm', 'time_filtered_total', { duration: formatDuration(filteredSeconds) }) }}</strong></p>
        </header>
        <table>
          <thead>
            <tr>
              <th v-for="column in printColumns" :key="column" scope="col">
                {{ t('ticky_crm', column) }}
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="entry in filteredEntries" :key="entry.id">
              <td>{{ entry.started_at ? formatInstant(entry.started_at, entry.time_zone) : formatDate(entry.work_date) }}</td>
              <td>{{ entry.ended_at ? formatInstant(entry.ended_at, entry.time_zone) : openStatus(entry) }}</td>
              <td>{{ entry.activity_type_name }}</td>
              <td>{{ entry.client_name }}</td>
              <td>{{ entry.project_name }}</td>
              <td>{{ entry.duration === null ? '–' : formatDuration(entry.duration) }}</td>
              <td>{{ entry.description }}</td>
              <td>{{ entry.person_name }}</td>
            </tr>
          </tbody>
        </table>
      </article>
    </div>
    <NcDialog
      v-if="creating"
      v-model:open="creating"
      :name="t('ticky_crm', timerDraft ? 'time_timer_complete' : 'time_add')"
      size="normal"
      :close-on-click-outside="!saving"
      :close-on-press-escape="!saving"
    >
      <div class="time-message">
        <FormError v-if="error" :message="error" />
        <TimeEntryForm
          ref="createForm"
          v-model="draft"
          :client-options="clientOptions"
          :project-options="projectOptions"
          :disabled="saving"
          @submit="create"
        />
      </div>
      <template #actions>
        <div class="time-dialog-actions">
          <NcButton :disabled="saving" @click="creating = false">
            {{ t('ticky_crm', 'time_cancel') }}
          </NcButton>
          <NcButton v-if="timerDraft" :disabled="saving" @click="discardTimer">
            {{ t('ticky_crm', 'time_timer_discard') }}
          </NcButton>
          <NcButton variant="primary" :disabled="saving" @click="create">
            {{ t('ticky_crm', timerDraft ? 'time_save' : 'time_add') }}
          </NcButton>
        </div>
      </template>
    </NcDialog>
    <NcDialog
      v-if="showExport"
      v-model:open="showExport"
      :name="t('ticky_crm', 'transfer_send_title')"
      size="normal"
    >
      <div class="time-message">
        <p v-if="loadingTargets" role="status">
          {{ t('ticky_crm', 'settings_loading') }}
        </p>
        <FormError v-else-if="targetsError" :message="t('ticky_crm', 'settings_error_load')" />
        <ExportRuleSettings
          v-else
          :targets="exportTargets"
          transfer-only
          @transfer-finished="showExport = false"
        />
      </div>
    </NcDialog>
    <NcDialog
      v-if="showImportQueue"
      v-model:open="showImportQueue"
      :name="t('ticky_crm', 'transfer_pending_title')"
      size="large"
    >
      <div class="time-message">
        <ImportQueueSettings @queue-status="setPendingImports" @imported="load" />
      </div>
    </NcDialog>
  </NcAppContent>
  <NcAppSidebar
    v-if="selected"
    :title="kindLabel(selected)"
    :subtitle="formatDate(selected.work_date)"
    active="time-details"
    @close="closeSidebar"
  >
    <NcAppSidebarTab id="time-details" :name="t('ticky_crm', 'tab_details')" :tab-index="0">
      <template #icon>
        <IconClockOutline :size="20" />
      </template>
      <div class="time-details">
        <p>{{ t('ticky_crm', 'time_user') }} · {{ selected.person_name }}</p>
        <p v-if="selected.locked_at" role="status">
          {{ t('ticky_crm', 'time_finalized') }}
        </p>
        <FormError v-if="error" :message="error" />
        <TimeEntryForm
          v-model="draft"
          :client-options="clientOptions"
          :project-options="projectOptions"
          :disabled="saving || !selected.editable"
          @submit="update"
        >
          <div v-if="selected.editable" class="time-actions">
            <NcButton type="submit" variant="primary" :disabled="saving">
              {{ t('ticky_crm', 'time_save') }}
            </NcButton>
            <NcButton v-if="!pendingAction" :disabled="saving" @click="pendingAction = 'finalize'">
              {{ t('ticky_crm', 'time_finalize') }}
            </NcButton>
            <NcButton v-if="!pendingAction" :disabled="saving" @click="pendingAction = 'delete'">
              {{ t('ticky_crm', 'time_delete') }}
            </NcButton>
          </div>
        </TimeEntryForm>
        <template v-if="selected.can_edit_import_assignment">
          <ImportAssignmentForm
            v-if="editingImportAssignment"
            :key="selected.id"
            :projects="projectOptions"
            :clients="clientOptions"
            :initial-project="selected.project_id"
            :initial-client="selected.client_uuid"
            :busy="saving"
            :submit-label="t('ticky_crm', 'time_save')"
            @save="saveImportAssignment"
            @cancel="editingImportAssignment = false"
          />
          <NcButton v-else :disabled="saving" @click="editingImportAssignment = true">
            {{ t('ticky_crm', 'transfer_assignment_edit') }}
          </NcButton>
        </template>
        <div v-if="pendingAction && selected.editable" class="time-actions">
          <span>{{ t('ticky_crm', pendingAction === 'finalize' ? 'time_confirm_finalize' : 'time_confirm_delete') }}</span>
          <NcButton
            v-if="pendingAction === 'finalize'"
            variant="primary"
            :disabled="saving"
            @click="finalize"
          >
            {{ t('ticky_crm', 'time_finalize') }}
          </NcButton>
          <NcButton
            v-else
            variant="error"
            :disabled="saving"
            @click="remove"
          >
            {{ t('ticky_crm', 'time_delete') }}
          </NcButton>
          <NcButton :disabled="saving" @click="pendingAction = null">
            {{ t('ticky_crm', 'time_cancel') }}
          </NcButton>
        </div>
      </div>
    </NcAppSidebarTab>
  </NcAppSidebar>
</template>

<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { t } from '@nextcloud/l10n'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcAppSidebar from '@nextcloud/vue/components/NcAppSidebar'
import NcAppSidebarTab from '@nextcloud/vue/components/NcAppSidebarTab'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import IconClockOutline from 'vue-material-design-icons/ClockOutline.vue'
import IconPlus from 'vue-material-design-icons/Plus.vue'
import IconPlay from 'vue-material-design-icons/Play.vue'
import IconStop from 'vue-material-design-icons/Stop.vue'
import IconPrinter from 'vue-material-design-icons/Printer.vue'
import IconUpload from 'vue-material-design-icons/Upload.vue'
import IconInboxArrowDown from 'vue-material-design-icons/InboxArrowDown.vue'
import FormError from './FormError.vue'
import ExportRuleSettings from './ExportRuleSettings.vue'
import ImportQueueSettings from './ImportQueueSettings.vue'
import TickyColumn from './TickyColumn.vue'
import TickyHeader from './TickyHeader.vue'
import TickyTable from './TickyTable.vue'
import TimeEntryForm from './TimeEntryForm.vue'
import ImportAssignmentForm from './ImportAssignmentForm.vue'
import { sortByName } from '../utils/sortByName'
import { loadActivityTypes, timeKinds } from '../services/activityTypeService'
import { printTimeEntries } from '../utils/printTimeEntries'
import { inputOffset, toIntervalTimestamp, toLocalInput } from '../utils/timeInterval'

const props = defineProps({ clients: { type: Array, required: true } })
const base = '/apps/ticky_crm/api/v1'
const url = generateUrl(`${base}/time-entries`)
const entries = ref([])
const projects = ref([])
const selected = ref(null)
const draft = ref({})
const createForm = ref(null)
const creating = ref(false)
const transferActions = ref({})
const showExport = ref(false)
const showImportQueue = ref(false)
const exportTargets = ref([])
const loadingTargets = ref(false)
const targetsError = ref(false)
const pendingAction = ref(null)
const editingImportAssignment = ref(false)
const loading = ref(true)
const loadFailed = ref(false)
const saving = ref(false)
const error = ref('')
const printReport = ref(null)
const printError = ref(false)
const preparingPrint = ref(false)
const timerError = ref('')
const timer = computed(() => entries.value.find(entry => entry.editable && entry.started_at && !entry.ended_at))
const timeRowClass = entry => entry.started_at && !entry.ended_at && !entry.stopped_at ? 'is-running-timer' : ''
const timerDraft = ref(null)
const now = ref(Date.now())
const elapsed = computed(() => timer.value
  ? Math.max(0, Math.floor(((timer.value.stopped_at ? Date.parse(timer.value.stopped_at) : now.value) - Date.parse(timer.value.started_at)) / 1000))
  : 0)
const filters = ref({ from: '', to: '', client: '', project: '', person: '' })
const filterClients = computed(() => [...new Map(entries.value
  .filter(entry => entry.client_uuid)
  .map(entry => [entry.client_uuid, entry.client_name]))].sort(([, a], [, b]) => a.localeCompare(b)))
const filterPeople = computed(() => {
  const people = new Map()
  for (const { user_id, person_key, person_name } of entries.value) {
    if (!people.has(person_key) || (people.get(person_key) === user_id && person_name !== user_id)) {
      people.set(person_key, person_name)
    }
  }
  return [...people].sort(([, a], [, b]) => a.localeCompare(b))
})
const filteredEntries = computed(() => {
  const { from, to, client, project, person } = filters.value
  return entries.value.filter(entry =>
    (!from || entry.work_date >= from) && (!to || entry.work_date <= to)
    && (!client || entry.client_uuid === client) && (!project || entry.project_id === project)
    && (!person || entry.person_key === person))
})
const filteredSeconds = computed(() => filteredEntries.value.reduce((sum, entry) => sum + (entry.duration ?? 0), 0))
let ticker
let transferTicker
let loadingTransferActions = false
let queueRevision = 0
const clientOptions = computed(() => sortByName(props.clients).map(client => ({
  uuid: client.uuid,
  label: client.client_number ? `${client.name} (${client.client_number})` : client.name,
})))
const projectOptions = computed(() => sortByName(projects.value).map(project => ({
  ...project,
  label: `${project.name} (${project.number})`,
})))
const dateFormat = new Intl.DateTimeFormat(document.documentElement.lang || undefined, { timeZone: 'UTC' })
const formatDate = date => dateFormat.format(new Date(date))
const browserZone = Intl.DateTimeFormat().resolvedOptions().timeZone
const formatInstant = (instant, zone) => new Intl.DateTimeFormat(document.documentElement.lang || undefined, {
  timeZone: zone,
  dateStyle: 'short',
  timeStyle: 'short',
}).format(new Date(instant))
const formatDuration = seconds => t('ticky_crm', 'time_duration', {
  hours: Math.floor(seconds / 3600),
  minutes: Math.floor(seconds / 60) % 60,
})
const formatTimerDuration = seconds => t('ticky_crm', seconds < 3600
  ? (seconds < 60 ? 'time_timer_seconds' : 'time_timer_minutes_seconds')
  : 'time_interval_duration', {
  hours: Math.floor(seconds / 3600),
  minutes: Math.floor(seconds / 60) % 60,
  seconds: seconds % 60,
})
const openStatus = entry => !entry.started_at ? '–' : t('ticky_crm', entry.stopped_at ? 'time_timer_incomplete' : 'time_timer_running')
const kindLabel = entry => timeKinds.value.find(kind => kind.id === entry.kind_id)?.name ?? t('ticky_crm', 'time_kind_' + entry.kind)
const printColumns = ['time_start', 'time_end', 'time_category', 'nav_clients', 'time_project', 'time_duration_label', 'time_description', 'time_user']
const printFilters = computed(() => {
  const { from, to, client, project, person } = filters.value
  return [
    ['time_filter_from', from && formatDate(from)],
    ['time_filter_to', to && formatDate(to)],
    ['nav_clients', filterClients.value.find(([uuid]) => uuid === client)?.[1]],
    ['time_project', projectOptions.value.find(item => item.id === project)?.label],
    ['time_user', filterPeople.value.find(([id]) => id === person)?.[1]],
  ].filter(([, value]) => value).map(([label, value]) => [t('ticky_crm', label), value])
})

async function printOverview() {
  if (preparingPrint.value) return
  printError.value = false
  preparingPrint.value = true
  await nextTick()
  try {
    if (printReport.value) {
      printError.value = !printTimeEntries(printReport.value, t('ticky_crm', 'nav_time_entries'))
    }
  } catch {
    printError.value = true
  } finally {
    preparingPrint.value = false
  }
}

function openEntry(entry) {
  if (saving.value || creating.value) return
  if (entry.editable && entry.started_at && !entry.ended_at) {
    if (entry.stopped_at) finishTimer()
    return
  }
  selected.value = entry
  editingImportAssignment.value = false
  draft.value = {
    ...entry,
    client: entry.client_uuid
      ? clientOptions.value.find(client => client.uuid === entry.client_uuid) ?? { uuid: entry.client_uuid, label: entry.client_name }
      : null,
    start: entry.started_at ? toLocalInput(new Date(entry.started_at)) : '',
    end: entry.ended_at ? toLocalInput(new Date(entry.ended_at)) : '',
    start_offset: inputOffset(entry.started_at),
    end_offset: inputOffset(entry.ended_at),
    time_zone: entry.time_zone || browserZone,
    project: projectOptions.value.find(project => project.id === entry.project_id)
      ?? (entry.project_id ? { id: entry.project_id, label: entry.project_name } : null),
  }
  error.value = ''
  pendingAction.value = null
}

function closeSidebar() {
  if (saving.value) return
  selected.value = null
  error.value = ''
  pendingAction.value = null
}

function startCreate() {
  closeSidebar()
  timerDraft.value = null
  draft.value = { kind: 'activity', kind_id: 'activity', activity_type_id: null, client: null, project: null, start: '', end: '', start_offset: '', end_offset: '', time_zone: browserZone, description: '' }
  creating.value = true
}

async function startTimer() {
  if (saving.value || loading.value) return
  saving.value = true
  timerError.value = ''
  try {
    await axios.post(`${url}/timer`, { time_zone: browserZone })
    now.value = Date.now()
    await load()
  } catch (cause) {
    if (cause.response?.status === 409) await load()
    else timerError.value = t('ticky_crm', 'time_timer_start_error')
  } finally {
    saving.value = false
  }
}

async function finishTimer() {
  if (!timer.value || saving.value || loading.value) return
  if (!timer.value.stopped_at) {
    saving.value = true
    timerError.value = ''
    try {
      await axios.post(`${url}/${timer.value.id}/stop`)
      await load()
    } catch {
      timerError.value = t('ticky_crm', 'time_timer_stop_error')
      await load()
    } finally {
      saving.value = false
    }
  }
  const entry = timer.value
  if (!entry?.stopped_at) return
  startCreate()
  timerDraft.value = entry
  const start = new Date(entry.started_at)
  const end = new Date(entry.stopped_at)
  Object.assign(draft.value, {
    start: toLocalInput(start),
    end: toLocalInput(end),
    start_offset: inputOffset(start.toISOString()),
    end_offset: inputOffset(end.toISOString()),
    time_zone: entry.time_zone,
  })
}

async function discardTimer() {
  if (saving.value || !timerDraft.value) return
  saving.value = true
  try {
    const { id } = timerDraft.value
    await axios.delete(`${url}/${id}/timer`)
    entries.value = entries.value.filter(entry => entry.id !== id)
    timerDraft.value = null
    creating.value = false
  } catch {
    error.value = t('ticky_crm', 'time_delete_error')
  } finally {
    saving.value = false
  }
}

async function load() {
  loading.value = true
  loadFailed.value = false
  try {
    const [entryResponse, projectResponse] = await Promise.all([
      axios.get(url),
      axios.get(generateUrl(`${base}/projects`)),
      loadActivityTypes(),
    ])
    entries.value = entryResponse.data.map(entry => ({
      ...entry,
      person_key: entry.person_key ?? entry.user_id,
      person_name: entry.person_name || entry.user_id,
      duration: entry.ended_at ? (Date.parse(entry.ended_at) - Date.parse(entry.started_at)) / 1000
        : entry.started_at ? null : entry.minutes * 60,
    }))
    projects.value = projectResponse.data
  } catch {
    loadFailed.value = true
  } finally {
    loading.value = false
  }
}

async function loadTransferActions() {
  if (loadingTransferActions || transferActions.value.can_manage === false) return
  loadingTransferActions = true
  const revision = queueRevision
  try {
    const { data } = await axios.get(`${url}/transfer-actions`)
    if (revision !== queueRevision) data.has_pending_imports = transferActions.value.has_pending_imports
    transferActions.value = data
  } catch {
    // Keep the last known action visibility if a background refresh fails.
  } finally {
    loadingTransferActions = false
  }
}

function setPendingImports(hasPendingImports) {
  queueRevision += 1
  transferActions.value.has_pending_imports = hasPendingImports
}

async function openExport() {
  if (loadingTargets.value) return
  showExport.value = true
  loadingTargets.value = true
  targetsError.value = false
  try {
    const { data } = await axios.get(generateUrl(`${base}/settings/transfers`))
    exportTargets.value = data.targets
  } catch {
    targetsError.value = true
  } finally {
    loadingTargets.value = false
  }
}

async function save(entry = null) {
  if (saving.value || loading.value) return
  const { client, project, kind, kind_id, activity_type_id, start, end, start_offset, end_offset, time_zone, description } = draft.value
  const legacyWithoutInterval = entry && !entry.started_at && !entry.ended_at && !start && !end
  const started_at = toIntervalTimestamp(start, start_offset)
  const ended_at = toIntervalTimestamp(end, end_offset)
  if (!legacyWithoutInterval && (!started_at || !ended_at || !(Date.parse(ended_at) > Date.parse(started_at)))) {
    error.value = t('ticky_crm', 'time_invalid_interval')
    return
  }
  saving.value = true
  error.value = ''
  try {
    const payload = {
      kind, kind_id, activity_type_id, time_zone, description,
      started_at: legacyWithoutInterval ? '' : started_at,
      ended_at: legacyWithoutInterval ? '' : ended_at,
      client_uuid: client?.uuid ?? null,
      project_id: project?.id ?? null,
    }
    if (entry) {
      await axios.put(`${url}/${entry.id}`, payload)
    } else {
      await axios.post(url, payload)
    }
    creating.value = false
    timerDraft.value = null
    await load()
  } catch (cause) {
    const key = cause.response?.data?.error
    error.value = t('ticky_crm', ['time_invalid_project', 'time_invalid_interval', 'activity_type_invalid', 'time_kind_invalid'].includes(key) ? key : 'time_save_error')
  } finally {
    saving.value = false
  }
  if (entry && selected.value && !error.value && !loadFailed.value) {
    const refreshed = entries.value.find(item => item.id === entry.id)
    if (refreshed) openEntry(refreshed)
    else closeSidebar()
  }
}

async function create() {
  if (!saving.value && createForm.value?.validate()) await save(timerDraft.value)
}

function update() {
  if (selected.value?.editable) return save(selected.value)
}

async function saveImportAssignment(assignment) {
  if (saving.value || !selected.value?.can_edit_import_assignment) return
  const { id } = selected.value
  saving.value = true
  error.value = ''
  try {
    await axios.put(`${url}/${id}/import-assignment`, assignment)
    editingImportAssignment.value = false
    await load()
  } catch (failure) {
    const key = failure.response?.data?.error === 'invalid_project_client'
      ? 'transfer_rule_invalid_project'
      : 'transfer_assignment_error'
    error.value = t('ticky_crm', key)
  } finally {
    saving.value = false
  }
  if (selected.value?.id === id && !error.value && !loadFailed.value) {
    const refreshed = entries.value.find(entry => entry.id === id)
    if (refreshed) openEntry(refreshed)
    else closeSidebar()
  }
}

async function finalize() {
  if (saving.value || !selected.value?.editable) return
  const { id } = selected.value
  saving.value = true
  error.value = ''
  try {
    const { data } = await axios.post(`${url}/${id}/finalize`)
    const locked = { ...selected.value, editable: false, locked_at: data.locked_at }
    entries.value = entries.value.map(entry => entry.id === id ? locked : entry)
    selected.value = locked
    pendingAction.value = null
  } catch {
    error.value = t('ticky_crm', 'time_finalize_error')
  } finally {
    saving.value = false
  }
  if (selected.value?.id === id && !error.value) openEntry(selected.value)
}

async function remove() {
  if (saving.value || !selected.value?.editable) return
  const { id } = selected.value
  saving.value = true
  error.value = ''
  try {
    await axios.delete(`${url}/${id}`)
    entries.value = entries.value.filter(entry => entry.id !== id)
    selected.value = null
    pendingAction.value = null
  } catch {
    error.value = t('ticky_crm', 'time_delete_error')
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  ticker = window.setInterval(() => { now.value = Date.now() }, 1000)
  transferTicker = window.setInterval(loadTransferActions, 30000)
  window.addEventListener('focus', loadTransferActions)
  load()
  loadTransferActions()
})
onUnmounted(() => {
  window.clearInterval(ticker)
  window.clearInterval(transferTicker)
  window.removeEventListener('focus', loadTransferActions)
})
</script>

<style scoped>
.time-message {
  padding: 16px 24px;
}

.time-dialog-actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 8px;
  width: 100%;
  min-width: 0;
}

.time-dialog-actions > :deep(button) {
  flex: 0 0 auto;
  max-width: 100%;
}

.time-dialog-actions :deep(.button-vue__text) {
  white-space: normal;
  overflow-wrap: anywhere;
}

.time-filter-group {
  display: grid;
  gap: 12px;
  padding: 16px 24px;
}

.time-filters {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
}

.time-filters label {
  display: grid;
  gap: 4px;
  min-inline-size: 0;
  max-inline-size: min(16rem, 100%);
}

.time-filters select {
  max-inline-size: 100%;
  min-inline-size: 0;
  text-overflow: ellipsis;
}

.time-details {
  display: grid;
  gap: 16px;
  padding: 16px;
}

.time-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.time-row-button {
  padding: 0;
  border: 0;
  background: transparent;
  color: inherit;
}

:deep(.ticky-table tr.is-running-timer td) {
  background-color: color-mix(in srgb, var(--color-success, #228044) 12%, var(--color-main-background));
}

:deep(.ticky-table tr.is-running-timer:hover td),
:deep(.ticky-table tr.is-running-timer.is-selected td) {
  background-color: color-mix(in srgb, var(--color-success, #228044) 20%, var(--color-main-background));
}

.timer-duration {
  white-space: nowrap;
  font-variant-numeric: tabular-nums;
}
</style>
