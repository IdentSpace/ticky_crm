<template>
  <form class="assignment-form" @submit.prevent="submit">
    <label>
      {{ t('ticky_crm', 'transfer_rule_project') }}
      <select v-model="projectId" :disabled="busy" @change="changeProject">
        <option value="">{{ t('ticky_crm', 'transfer_assignment_none') }}</option>
        <option v-for="project in projects" :key="project.id" :value="String(project.id)">
          {{ project.number }} · {{ project.name }}
        </option>
      </select>
    </label>
    <label>
      {{ t('ticky_crm', 'transfer_rule_client') }}
      <select v-model="clientUuid" :disabled="busy" @change="confirmed = false">
        <option value="">{{ t('ticky_crm', 'transfer_assignment_none') }}</option>
        <option v-for="client in availableClients" :key="client.uuid" :value="client.uuid">
          {{ client.label || client.name }}
        </option>
      </select>
    </label>
    <div v-if="incomplete" class="assignment-warning">
      <p>{{ t('ticky_crm', 'transfer_assignment_warning') }}</p>
      <label class="assignment-confirmation">
        <input v-model="confirmed" type="checkbox" :disabled="busy">
        {{ t('ticky_crm', 'transfer_assignment_confirm') }}
      </label>
    </div>
    <div class="assignment-actions">
      <NcButton type="submit" variant="primary" :disabled="busy || (incomplete && !confirmed)">
        {{ submitLabel }}
      </NcButton>
      <NcButton :disabled="busy" @click="emit('cancel')">
        {{ t('ticky_crm', 'transfer_cancel') }}
      </NcButton>
    </div>
  </form>
</template>

<script setup>
import { computed, ref } from 'vue'
import { t } from '@nextcloud/l10n'
import { NcButton } from '@nextcloud/vue'

const props = defineProps({
  projects: { type: Array, required: true },
  clients: { type: Array, required: true },
  initialProject: { type: [Number, String], default: null },
  initialClient: { type: String, default: null },
  busy: { type: Boolean, default: false },
  submitLabel: { type: String, required: true },
})
const emit = defineEmits(['save', 'cancel'])
const projectId = ref(String(props.initialProject ?? ''))
const clientUuid = ref(props.initialClient ?? '')
const confirmed = ref(false)
const incomplete = computed(() => !projectId.value || !clientUuid.value)
const availableClients = computed(() => {
  const project = props.projects.find(item => String(item.id) === projectId.value)
  return project ? props.clients.filter(client => project.client_uuids.includes(client.uuid)) : props.clients
})

function changeProject() {
  confirmed.value = false
  if (!availableClients.value.some(client => client.uuid === clientUuid.value)) clientUuid.value = ''
}

function submit() {
  if (props.busy || (incomplete.value && !confirmed.value)) return
  emit('save', {
    project_id: projectId.value ? Number(projectId.value) : null,
    client_uuid: clientUuid.value || null,
    allow_unassigned: incomplete.value && confirmed.value,
  })
}
</script>

<style scoped>
.assignment-form, .assignment-form > label { display: grid; gap: 8px; }
.assignment-form select { width: 100%; }
.assignment-warning {
  display: grid;
  gap: 8px;
  padding: 8px 12px;
  color: var(--color-main-text);
  border: 1px solid var(--color-border);
  border-inline-start: 4px solid var(--color-warning);
}
.assignment-confirmation, .assignment-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
</style>
