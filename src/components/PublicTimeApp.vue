<template>
  <main class="public-time">
    <header class="portal-header">
      <h1>{{ t('ticky_crm', 'nav_time_entries') }}</h1>
      <NcButton v-if="authenticated" :disabled="busy" @click="logout">
        {{ t('ticky_crm', 'public_time_logout') }}
      </NcButton>
    </header>

    <p v-if="error" role="alert">
      {{ error }}
    </p>
    <p v-if="notice" role="status">
      {{ notice }}
    </p>

    <p v-if="initializing" role="status">
      {{ t('ticky_crm', 'time_loading') }}
    </p>
    <form v-else-if="screen === 'email'" @submit.prevent="requestCode">
      <label>
        {{ t('ticky_crm', 'public_time_email') }}
        <input
          v-model.trim="email"
          type="email"
          autocomplete="email"
          maxlength="254"
          required
        >
      </label>
      <NcButton type="submit" variant="primary" :disabled="busy">
        {{ t('ticky_crm', 'public_time_send_code') }}
      </NcButton>
    </form>
    <form v-else-if="screen === 'code'" @submit.prevent="verify">
      <label>
        {{ t('ticky_crm', 'public_time_code') }}
        <input
          v-model="code"
          inputmode="numeric"
          autocomplete="one-time-code"
          pattern="[0-9]{8}"
          maxlength="8"
          required
        >
      </label>
      <div class="portal-actions">
        <NcButton type="submit" variant="primary" :disabled="busy">
          {{ t('ticky_crm', 'public_time_verify') }}
        </NcButton>
        <NcButton :disabled="busy" @click="backToEmail">
          {{ t('ticky_crm', 'public_time_back_email') }}
        </NcButton>
      </div>
    </form>
    <div v-else-if="screen === 'menu'" class="portal-actions">
      <NcButton variant="primary" @click="openScreen('create')">
        {{ t('ticky_crm', 'public_time_create') }}
      </NcButton>
      <NcButton @click="openHours">
        {{ t('ticky_crm', 'public_time_hours') }}
      </NcButton>
    </div>
    <template v-else>
      <NcButton class="portal-back" :disabled="busy" @click="openScreen('menu')">
        {{ t('ticky_crm', 'public_time_back') }}
      </NcButton>
      <form v-if="screen === 'create'" @submit.prevent="save">
        <h2>{{ t('ticky_crm', 'public_time_create') }}</h2>
        <label>
          {{ t('ticky_crm', 'public_time_date') }}
          <input v-model="workDate" type="date" required>
        </label>
        <div class="portal-fields">
          <label>
            {{ t('ticky_crm', 'time_start') }}
            <input v-model="start" type="time" required>
          </label>
          <label>
            {{ t('ticky_crm', 'time_end') }}
            <input v-model="end" type="time" required>
          </label>
        </div>
        <label v-if="clients.length">
          {{ t('ticky_crm', 'nav_clients') }}
          <select v-model="client" @change="project = null">
            <option :value="null">—</option>
            <option v-for="item in clients" :key="item.uuid" :value="item.uuid">{{ item.name }}</option>
          </select>
        </label>
        <label v-if="availableProjects.length">
          {{ t('ticky_crm', 'time_project') }}
          <select v-model="project">
            <option :value="null">—</option>
            <option v-for="item in availableProjects" :key="item.id" :value="item.id">
              {{ item.name }} ({{ item.number }})
            </option>
          </select>
        </label>
        <label>
          {{ t('ticky_crm', 'time_description') }}
          <textarea v-model.trim="description" rows="3" maxlength="255" />
        </label>
        <p v-if="minutes > 0">
          {{ t('ticky_crm', 'time_duration_label') }} · {{ formatDuration(minutes) }}
        </p>
        <NcButton type="submit" variant="primary" :disabled="busy">
          {{ t('ticky_crm', 'time_save') }}
        </NcButton>
      </form>
      <section v-else>
        <h2>{{ t('ticky_crm', 'public_time_hours') }}</h2>
        <form class="portal-fields" @submit.prevent="loadHours">
          <label>
            {{ t('ticky_crm', 'time_filter_from') }}
            <input v-model="from" type="date" required>
          </label>
          <label>
            {{ t('ticky_crm', 'time_filter_to') }}
            <input v-model="to" type="date" required>
          </label>
          <NcButton type="submit" :disabled="busy">
            {{ t('ticky_crm', 'public_time_show') }}
          </NcButton>
        </form>
        <template v-if="hoursLoaded">
          <p class="portal-total">
            {{ t('ticky_crm', 'time_filtered_total', { duration: formatDuration(total) }) }}
          </p>
          <p v-if="!entries.length">
            {{ t('ticky_crm', 'time_filter_empty') }}
          </p>
          <ul v-else class="portal-entries">
            <li v-for="entry in entries" :key="entry.id">
              <strong>{{ displayDate(entry.work_date) }} · {{ formatDuration(entry.minutes) }}</strong>
              <p v-if="entry.started_at && entry.ended_at">
                {{ displayTime(entry.started_at, entry.time_zone) }} – {{ displayTime(entry.ended_at, entry.time_zone) }}
              </p>
              <p v-if="entry.client_name || entry.project_name">
                {{ [entry.client_name, entry.project_name].filter(Boolean).join(' · ') }}
              </p>
              <p v-if="entry.description">
                {{ entry.description }}
              </p>
              <p v-if="entry.locked_at">
                {{ t('ticky_crm', 'time_finalized') }}
              </p>
            </li>
          </ul>
        </template>
      </section>
    </template>
  </main>
</template>

<script setup>
import { getRequestToken } from '@nextcloud/auth'
import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import { computed, onMounted, ref } from 'vue'
import { toIntervalTimestamp, toLocalInput } from '../utils/timeInterval'

const api = generateUrl('/apps/ticky_crm/api/v1/public-time')
const screen = ref('email')
const authenticated = ref(false)
const initializing = ref(true)
const busy = ref(false)
const error = ref('')
const notice = ref('')
const email = ref('')
const code = ref('')
const clients = ref([])
const projects = ref([])
const client = ref(null)
const project = ref(null)
const description = ref('')
const start = ref('')
const end = ref('')
const today = toLocalInput(new Date()).slice(0, 10)
const workDate = ref(today)
const from = ref(today.slice(0, 7) + '-01')
const to = ref(today)
const entries = ref([])
const hoursLoaded = ref(false)
const timeZone = Intl.DateTimeFormat().resolvedOptions().timeZone
const locale = document.documentElement.lang || undefined

const availableProjects = computed(() => projects.value.filter(item => item.client_uuids.includes(client.value)))
const startedAt = computed(() => start.value && workDate.value ? toIntervalTimestamp(workDate.value + 'T' + start.value) : null)
const endedAt = computed(() => end.value && workDate.value ? toIntervalTimestamp(workDate.value + 'T' + end.value) : null)
const minutes = computed(() => {
  if (!startedAt.value || !endedAt.value) return 0
  return Math.floor((Date.parse(endedAt.value) - Date.parse(startedAt.value)) / 60000)
})
const total = computed(() => entries.value.reduce((sum, entry) => sum + entry.minutes, 0))

function formatDuration(value) {
  return t('ticky_crm', 'time_duration', { hours: Math.floor(value / 60), minutes: value % 60 })
}

function displayDate(value) {
  return new Intl.DateTimeFormat(locale, { dateStyle: 'short', timeZone: 'UTC' }).format(new Date(value))
}

function displayTime(value, zone) {
  return new Intl.DateTimeFormat(locale, { timeStyle: 'short', timeZone: zone || timeZone }).format(new Date(value))
}

async function request(path = '', data) {
  const options = { cache: 'no-store', headers: { Accept: 'application/json', requesttoken: getRequestToken() ?? '' } }
  if (data !== undefined) {
    options.method = 'POST'
    options.headers['Content-Type'] = 'application/json'
    options.body = JSON.stringify(data)
  }
  const response = await fetch(api + path, options)
  const result = await response.json().catch(() => null)
  if (!response.ok || result === null) {
    throw { status: response.status, key: result?.error }
  }
  return result
}

async function run(action, fallback = 'public_time_error') {
  if (busy.value) return
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    await action()
  } catch (failure) {
    if (failure.status === 401 && authenticated.value) {
      clearPrivateState()
      error.value = t('ticky_crm', 'public_time_expired')
    } else {
      const knownErrors = ['public_time_invalid_code', 'public_time_invalid_range', 'time_invalid_interval', 'time_invalid_project']
      const key = failure.status === 429 ? 'public_time_rate_limit' : (knownErrors.includes(failure.key) ? failure.key : fallback)
      error.value = t('ticky_crm', key)
    }
  } finally {
    busy.value = false
  }
}

function openScreen(next) {
  screen.value = next
  error.value = ''
  notice.value = ''
}

function backToEmail() {
  code.value = ''
  openScreen('email')
}

async function loadState() {
  const state = await request()
  authenticated.value = state.authenticated
  clients.value = state.clients
  projects.value = state.projects
  openScreen(state.authenticated ? 'menu' : 'email')
}

function requestCode() {
  return run(async () => {
    await request('/code', { email: email.value })
    code.value = ''
    openScreen('code')
    notice.value = t('ticky_crm', 'public_time_code_sent')
  })
}

function verify() {
  return run(async () => {
    await request('/verify', { code: code.value })
    code.value = ''
    email.value = ''
    await loadState()
  })
}

function clearPrivateState() {
  authenticated.value = false
  entries.value = []
  clients.value = []
  projects.value = []
  client.value = null
  project.value = null
  start.value = ''
  end.value = ''
  description.value = ''
  backToEmail()
}

function logout() {
  return run(async () => {
    await request('/logout', {})
    clearPrivateState()
  })
}

function save() {
  if (minutes.value < 1) {
    error.value = t('ticky_crm', 'time_invalid_interval')
    return
  }
  return run(async () => {
    await request('/entries', {
      started_at: startedAt.value,
      ended_at: endedAt.value,
      time_zone: timeZone,
      client_uuid: client.value,
      project_id: project.value,
      description: description.value,
    })
    start.value = ''
    end.value = ''
    description.value = ''
    openScreen('menu')
    notice.value = t('ticky_crm', 'public_time_saved')
  }, 'time_save_error')
}

function loadHours() {
  hoursLoaded.value = false
  return run(async () => {
    entries.value = await request('/entries?' + new URLSearchParams({ from: from.value, to: to.value }))
    hoursLoaded.value = true
  }, 'time_load_error')
}

function openHours() {
  openScreen('hours')
  return loadHours()
}

onMounted(async () => {
  await run(loadState)
  initializing.value = false
})
</script>

<style scoped>
:global(#ticky-crm-public-time) {
  box-sizing: border-box;
  display: grid;
  place-items: center;
  width: 100%;
  min-height: calc(100dvh - var(--header-height, 50px) - 48px);
  padding: 16px;
}

.public-time {
  box-sizing: border-box;
  width: min(100%, 42rem);
  min-width: 0;
  padding: clamp(16px, 4vw, 32px);
  border: 1px solid var(--color-border);
  border-radius: var(--border-radius-large);
  background: var(--color-main-background);
  color: var(--color-main-text);
}

.portal-header,
.portal-actions,
.portal-fields {
  display: flex;
  align-items: end;
  flex-wrap: wrap;
  gap: 12px;
}

.portal-header {
  align-items: center;
  justify-content: space-between;
  margin-bottom: 16px;
}

.public-time h1,
.public-time h2 {
  margin: 0;
}

.public-time h1 {
  font-size: clamp(1.75rem, 5vw, 2.5rem);
  line-height: 1.15;
}

.public-time form,
.public-time label {
  display: grid;
  gap: 6px;
  min-width: 0;
}

.public-time form {
  gap: 16px;
}

.public-time form.portal-fields {
  display: flex;
}

.public-time input,
.public-time select,
.public-time textarea {
  box-sizing: border-box;
  width: 100%;
  margin: 0;
}

.public-time [role='alert'] {
  color: var(--color-error-text, var(--color-error));
  margin-bottom: 12px;
}

.public-time [role='status'],
.portal-back {
  margin-bottom: 12px;
}

.portal-total,
.portal-entries {
  margin-top: 16px;
}

.portal-entries li {
  border-top: 1px solid var(--color-border);
  padding: 12px 0;
  overflow-wrap: anywhere;
}
</style>
