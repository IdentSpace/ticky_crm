<template>
  <section class="import-queue" :aria-busy="busy">
    <div class="queue-heading">
      <NcButton :disabled="busy" @click="refresh">
        {{ t('ticky_crm', 'transfer_pending_refresh') }}
      </NcButton>
    </div>
    <FormError v-if="error" :message="error" />
    <p v-if="message" role="status">
      {{ message }}
    </p>
    <p v-if="loaded && !groups.length">
      {{ t('ticky_crm', 'transfer_pending_empty') }}
    </p>
    <article v-for="group in groups" :key="groupKey(group)" class="queue-group">
      <h4>{{ group.source_name }} · {{ group.project_name || group.external_project_id }}</h4>
      <details>
        <summary>{{ t('ticky_crm', 'transfer_pending_entries', { count: group.entries.length, project: group.external_project_id }) }}</summary>
        <ul class="queue-entries">
          <li v-for="entry in group.entries" :key="entry.id">
            {{ entry.work_date }} · {{ entry.person_name || entry.user_id }} · {{ entry.minutes }} min · {{ entry.description }}
            <NcButton :disabled="busy" @click="editEntry(group, entry)">
              {{ t('ticky_crm', 'transfer_pending_assign_entry') }}
            </NcButton>
          </li>
        </ul>
      </details>
      <template v-if="activeEntry?.group === groupKey(group)">
        <p>{{ t('ticky_crm', 'transfer_pending_entry_caption', { id: activeEntry.id }) }}</p>
        <ImportAssignmentForm
          :key="activeEntry.id"
          :projects="projects"
          :clients="clients"
          :busy="busy"
          :submit-label="t('ticky_crm', 'transfer_pending_import_entry')"
          @save="resolveEntry(group, $event)"
          @cancel="activeEntry = null"
        />
      </template>
      <form v-if="activeGroup === groupKey(group)" class="queue-form" @submit.prevent="resolve(group)">
        <label>
          {{ t('ticky_crm', 'transfer_rule_project') }}
          <select v-model="projectId" required @change="selectProject">
            <option value="" disabled>{{ t('ticky_crm', 'transfer_rule_select') }}</option>
            <option v-for="project in projects" :key="project.id" :value="String(project.id)">
              {{ project.number }} · {{ project.name }}
            </option>
          </select>
        </label>
        <label>
          {{ t('ticky_crm', 'transfer_rule_client') }}
          <select v-model="clientId" required :disabled="!projectClients.length">
            <option value="" disabled>{{ t('ticky_crm', 'transfer_rule_select') }}</option>
            <option v-for="client in projectClients" :key="client.id" :value="String(client.id)">
              {{ client.name }}
            </option>
          </select>
        </label>
        <div class="queue-actions">
          <NcButton type="submit" variant="primary" :disabled="busy || !projectId || !clientId">
            {{ t('ticky_crm', 'transfer_pending_apply') }}
          </NcButton>
          <NcButton :disabled="busy" @click="activeGroup = ''">
            {{ t('ticky_crm', 'transfer_cancel') }}
          </NcButton>
        </div>
      </form>
      <NcButton v-else :disabled="busy" @click="edit(group)">
        {{ t('ticky_crm', 'transfer_pending_assign') }}
      </NcButton>
    </article>
  </section>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { t } from '@nextcloud/l10n'
import { NcButton } from '@nextcloud/vue'
import FormError from './FormError.vue'
import ImportAssignmentForm from './ImportAssignmentForm.vue'

const emit = defineEmits(['queue-status', 'imported'])
const endpoint = generateUrl('/apps/ticky_crm/api/v1/settings/transfers/import-queue')
const groups = ref([])
const projects = ref([])
const clients = ref([])
const activeGroup = ref('')
const activeEntry = ref(null)
const projectId = ref('')
const clientId = ref('')
const loaded = ref(false)
const busy = ref(false)
const error = ref('')
const message = ref('')
const projectClients = computed(() => {
  const project = projects.value.find(project => String(project.id) === projectId.value)
  return project ? clients.value.filter(client => project.client_uuids.includes(client.uuid)) : []
})

const groupKey = group => `${group.source_instance_id}:${group.external_project_id}`

async function load() {
  const { data } = await axios.get(endpoint)
  groups.value = data.groups
  projects.value = data.projects
  clients.value = data.clients
  loaded.value = true
  emit('queue-status', groups.value.length > 0)
}

async function run(action, errorKey) {
  if (busy.value) return
  busy.value = true
  error.value = ''
  message.value = ''
  try {
    await action()
  } catch (failure) {
    const key = failure.response?.data?.error === 'invalid_project_client' ? 'transfer_rule_invalid_project' : errorKey
    error.value = t('ticky_crm', key)
  } finally {
    busy.value = false
  }
}

function refresh() {
  return run(load, 'settings_error_load')
}

function edit(group) {
  activeEntry.value = null
  activeGroup.value = groupKey(group)
  projectId.value = ''
  clientId.value = ''
}

function editEntry(group, entry) {
  activeGroup.value = ''
  activeEntry.value = { group: groupKey(group), id: entry.id }
}

function resolveEntry(group, assignment) {
  return run(async () => {
    const { data } = await axios.post(`${endpoint}/resolve-entry`, {
      ...assignment,
      source_instance_id: group.source_instance_id,
      external_id: activeEntry.value.id,
    })
    activeEntry.value = null
    message.value = t('ticky_crm', 'transfer_pending_resolved', { count: data.imported })
    emit('imported')
    await load()
  }, 'transfer_pending_error')
}

function selectProject() {
  clientId.value = projectClients.value.length === 1 ? String(projectClients.value[0].id) : ''
}

function resolve(group) {
  return run(async () => {
    const { data } = await axios.post(`${endpoint}/resolve`, {
      source_instance_id: group.source_instance_id,
      external_project_id: group.external_project_id,
      project_id: Number(projectId.value),
      client_id: Number(clientId.value),
    })
    activeGroup.value = ''
    message.value = t('ticky_crm', 'transfer_pending_resolved', { count: data.imported })
    emit('imported')
    await load()
  }, 'transfer_pending_error')
}

onMounted(refresh)
</script>

<style scoped>
.import-queue, .queue-group, .queue-form, .queue-form label { display: grid; gap: 8px; }
.queue-heading, .queue-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.queue-heading { justify-content: flex-end; }
.queue-group { border-block-start: 1px solid var(--color-border); padding-block: 12px; }
.queue-group h4 { margin: 0; font-weight: 600; }
.queue-group > button { justify-self: start; }
.queue-entries { max-height: 200px; overflow: auto; }
.queue-entries li { margin-block: 4px; overflow-wrap: anywhere; }
.queue-form select { width: 100%; }
</style>
