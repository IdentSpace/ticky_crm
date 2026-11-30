<template>
  <NcAppContent :page-heading="t('ticky_crm', 'nav_projects')">
    <TickyHeader
      :title="t('ticky_crm', 'nav_projects')"
      :subtitle="n('ticky_crm', 'project_count_singular', 'project_count_plural', projects.length, { count: projects.length })"
    >
      <template #actions>
        <NcButton variant="primary" :disabled="loading || saving" @click="startCreate">
          <template #icon>
            <IconPlus :size="20" />
          </template>
          {{ t('ticky_crm', 'project_create') }}
        </NcButton>
      </template>
    </TickyHeader>
    <div v-if="loadFailed" class="project-message" role="alert">
      <p>{{ t('ticky_crm', 'project_load_error') }}</p>
      <NcButton @click="load">
        {{ t('ticky_crm', 'product_retry') }}
      </NcButton>
    </div>
    <p v-if="loading" class="project-message" role="status">
      {{ t('ticky_crm', 'project_loading') }}
    </p>
    <p v-else-if="!loadFailed && !projects.length" class="project-message">
      {{ t('ticky_crm', 'project_empty') }}
    </p>
    <TickyTable
      v-if="rows.length"
      :value="rows"
      default-sort-field="name"
      @row-click="edit"
    >
      <TickyColumn
        sortable
        field="name"
        :header="t('ticky_crm', 'project_name')"
        max-width="250px"
      />
      <template #name="{ data }">
        <button class="project-name" type="button" :disabled="saving">
          {{ data.name }}
        </button>
      </template>
      <TickyColumn sortable field="number" :header="t('ticky_crm', 'project_number')" />
      <TickyColumn field="description" :header="t('ticky_crm', 'project_description')" max-width="360px" />
      <TickyColumn
        sortable
        field="clientCount"
        align="center"
        :header="t('ticky_crm', 'nav_clients')"
      />
      <template #clientCount="{ data }">
        <span :title="clientLabels(data)">{{ data.clientCount }}</span>
      </template>
    </TickyTable>

    <NcDialog
      v-if="creating"
      v-model:open="creating"
      :name="t('ticky_crm', 'project_create')"
      :buttons="createButtons"
      :close-on-click-outside="!saving"
      :close-on-press-escape="!saving"
    >
      <div class="project-dialog">
        <FormError v-if="error" :message="error" />
        <ProjectForm
          ref="createForm"
          v-model="newProject"
          :client-options="clientOptions"
          :disabled="saving"
          @submit="create"
        />
      </div>
    </NcDialog>
  </NcAppContent>

  <NcAppSidebar
    v-if="selected"
    :title="selected.name"
    :subtitle="selected.number"
    active="project-details"
    @close="closeSidebar"
  >
    <NcAppSidebarTab id="project-details" :name="t('ticky_crm', 'tab_details')" :tab-index="0">
      <template #icon>
        <IconFolderOutline :size="20" />
      </template>
      <div class="project-details">
        <FormError v-if="error && !creating" :message="error" />
        <ProjectForm
          v-model="draft"
          :client-options="clientOptions"
          :disabled="saving || creating"
          @submit="update"
        >
          <div class="project-actions">
            <NcButton type="submit" variant="primary" :disabled="saving || creating">
              {{ t('ticky_crm', saving ? 'client_saving' : 'client_save') }}
            </NcButton>
            <NcButton v-if="!confirmDelete" :disabled="saving || creating" @click="confirmDelete = true">
              {{ t('ticky_crm', 'time_delete') }}
            </NcButton>
          </div>
        </ProjectForm>
        <div v-if="confirmDelete" class="project-actions">
          <span>{{ t('ticky_crm', 'project_confirm_delete') }}</span>
          <NcButton variant="error" :disabled="saving || creating" @click="remove">
            {{ t('ticky_crm', 'time_delete') }}
          </NcButton>
          <NcButton :disabled="saving || creating" @click="confirmDelete = false">
            {{ t('ticky_crm', 'client_cancel') }}
          </NcButton>
        </div>
      </div>
    </NcAppSidebarTab>
  </NcAppSidebar>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import axios from '@nextcloud/axios'
import { t, n } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcAppSidebar from '@nextcloud/vue/components/NcAppSidebar'
import NcAppSidebarTab from '@nextcloud/vue/components/NcAppSidebarTab'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import IconFolderOutline from 'vue-material-design-icons/FolderOutline.vue'
import IconPlus from 'vue-material-design-icons/Plus.vue'
import FormError from './FormError.vue'
import ProjectForm from './ProjectForm.vue'
import TickyColumn from './TickyColumn.vue'
import TickyHeader from './TickyHeader.vue'
import TickyTable from './TickyTable.vue'
import { sortByName } from '../utils/sortByName'

const props = defineProps({ clients: { type: Array, required: true } })
const url = generateUrl('/apps/ticky_crm/api/v1/projects')
const projects = ref([])
const selected = ref(null)
const draft = ref({})
const newProject = ref({})
const createForm = ref(null)
const creating = ref(false)
const confirmDelete = ref(false)
const error = ref('')
const loadFailed = ref(false)
const loading = ref(true)
const saving = ref(false)
const rows = computed(() => projects.value.map(project => ({ ...project, clientCount: project.client_uuids.length })))
const clientOptions = computed(() => sortByName(props.clients).map(client => ({
  uuid: client.uuid,
  label: client.client_number ? `${client.name} (${client.client_number})` : client.name,
})))
const clientsByUuid = computed(() => new Map(clientOptions.value.map(client => [client.uuid, client])))
const projectClients = project => project.client_uuids.map(uuid => clientsByUuid.value.get(uuid) ?? { uuid, label: uuid })
const clientLabels = project => projectClients(project).map(client => client.label).join(', ')

function edit(project) {
  if (saving.value) return
  selected.value = project
  draft.value = { ...project, clients: projectClients(project) }
  confirmDelete.value = false
  error.value = ''
}

function closeSidebar() {
  if (saving.value) return
  selected.value = null
  confirmDelete.value = false
  error.value = ''
}

function startCreate() {
  closeSidebar()
  newProject.value = { number: '', name: '', description: '', clients: [] }
  creating.value = true
}

async function load() {
  loading.value = true
  loadFailed.value = false
  try {
    projects.value = (await axios.get(url)).data
  } catch {
    loadFailed.value = true
  } finally {
    loading.value = false
  }
}

async function save(project, id = null) {
  if (saving.value) return
  saving.value = true
  error.value = ''
  const { number, name, description, clients } = project
  const data = { number, name, description, client_uuids: clients.map(client => client.uuid) }
  let saved
  try {
    const response = id ? await axios.put(`${url}/${id}`, data) : await axios.post(url, data)
    saved = response.data
    projects.value = [...projects.value.filter(item => item.id !== saved.id), saved]
    creating.value = false
  } catch (cause) {
    const key = cause.response?.data?.error
    error.value = t('ticky_crm', key === 'project_duplicate_number' ? key : 'project_save_error')
  } finally {
    saving.value = false
  }
  if (saved) edit(saved)
}

async function create() {
  if (!saving.value && createForm.value?.validate()) await save(newProject.value)
  return false
}

const update = () => save(draft.value, selected.value.id)
const createButtons = computed(() => [
  { label: t('ticky_crm', 'client_cancel'), callback: () => { creating.value = false }, disabled: saving.value },
  { label: t('ticky_crm', saving.value ? 'client_saving' : 'project_create'), variant: 'primary', callback: create, disabled: saving.value },
])

async function remove() {
  if (saving.value) return
  const id = selected.value.id
  saving.value = true
  error.value = ''
  try {
    await axios.delete(`${url}/${id}`)
    projects.value = projects.value.filter(item => item.id !== id)
    selected.value = null
    confirmDelete.value = false
  } catch {
    error.value = t('ticky_crm', 'project_delete_error')
  } finally {
    saving.value = false
  }
}

onMounted(load)
</script>

<style scoped>
.project-message,
.project-dialog {
  padding: 16px 24px;
}

.project-details {
  display: grid;
  gap: 16px;
  padding: 16px;
}

.project-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
}

.project-name {
  display: block;
  max-width: 100%;
  padding: 0;
  border: 0;
  background: transparent;
  color: inherit;
  text-align: start;
  text-overflow: ellipsis;
  overflow: hidden;
}
</style>
