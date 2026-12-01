<template>
  <section class="export-rules" :aria-busy="busy">
    <h3>{{ t('ticky_crm', 'transfer_rules') }}</h3>
    <p v-if="error" class="rule-error" role="alert">
      {{ error }}
    </p>
    <ul class="rules">
      <li v-for="rule in rules" :key="rule.id">
        <span>{{ ruleLabel(rule) }}</span>
        <div class="rule-actions">
          <NcButton :disabled="busy" @click="openTransfer(rule)">
            {{ t('ticky_crm', 'transfer_send_title') }}
          </NcButton>
          <NcButton v-if="!transferOnly" :disabled="busy" @click="edit(rule)">
            {{ t('ticky_crm', 'transfer_edit') }}
          </NcButton>
          <NcButton v-if="!transferOnly" :disabled="busy" @click="remove(rule)">
            {{ t('ticky_crm', 'transfer_rule_remove') }}
          </NcButton>
        </div>
      </li>
    </ul>
    <p v-if="transferOnly && !busy && !error && !rules.length">
      {{ t('ticky_crm', 'transfer_no_export_rules') }}
    </p>
    <p v-else-if="!transferOnly && !targets.length">
      {{ t('ticky_crm', 'transfer_rule_needs_target') }}
    </p>
    <form v-else-if="!transferOnly" class="rule-form" @submit.prevent="save">
      <label>
        {{ t('ticky_crm', 'transfer_rule_client') }}
        <select v-model="form.client_id" required @change="form.project_id = ''">
          <option value="" disabled>{{ t('ticky_crm', 'transfer_rule_select') }}</option>
          <option v-for="client in clients" :key="client.id" :value="String(client.id)">{{ client.name }}</option>
        </select>
      </label>
      <label>
        {{ t('ticky_crm', 'transfer_rule_project') }}
        <select v-model="form.project_id" required :disabled="!form.client_id">
          <option value="" disabled>{{ t('ticky_crm', 'transfer_rule_select') }}</option>
          <option v-for="project in clientProjects" :key="project.id" :value="String(project.id)">
            {{ project.number }} · {{ project.name }}
          </option>
        </select>
      </label>
      <p v-if="form.client_id && !clientProjects.length">
        {{ t('ticky_crm', 'transfer_rule_no_projects') }}
      </p>
      <label>
        {{ t('ticky_crm', 'transfer_rule_target') }}
        <select v-model="form.target_instance_id" required>
          <option value="" disabled>{{ t('ticky_crm', 'transfer_rule_select') }}</option>
          <option v-for="target in targets" :key="target.id" :value="target.id">{{ target.name }}</option>
        </select>
      </label>
      <div class="rule-actions">
        <NcButton type="submit" :disabled="busy || !canSave">
          {{ t('ticky_crm', form.id ? 'settings_save' : 'transfer_rule_add') }}
        </NcButton>
        <NcButton v-if="form.id" :disabled="busy" @click="reset">
          {{ t('ticky_crm', 'transfer_cancel') }}
        </NcButton>
      </div>
    </form>
    <p v-if="transferSuccess && !transferOpen" role="status">
      {{ transferSuccess }}
    </p>
    <NcDialog
      v-if="transferRule"
      v-model:open="transferOpen"
      :name="t('ticky_crm', 'transfer_send_title')"
      :buttons="transferButtons"
      :close-on-click-outside="!sending"
      :close-on-press-escape="!sending"
      size="normal"
    >
      <div class="transfer-preview" :aria-busy="loadingPreview || sending">
        <FormError v-if="transferError" :message="transferError" />
        <p v-if="transferSuccess" role="status">
          {{ transferSuccess }}
        </p>
        <p v-else-if="loadingPreview">
          {{ t('ticky_crm', 'settings_loading') }}
        </p>
        <template v-else-if="preview">
          <p>{{ t('ticky_crm', 'transfer_send_summary', { target: preview.target, count: preview.entries.length }) }}</p>
          <p v-if="preview.more">
            {{ t('ticky_crm', 'transfer_send_more') }}
          </p>
          <p v-if="!preview.entries.length">
            {{ t('ticky_crm', 'transfer_send_empty') }}
          </p>
          <ul v-else class="transfer-entries">
            <li v-for="entry in preview.entries" :key="entry.id">
              <details>
                <summary>{{ entry.work_date }} · {{ entry.person_name || entry.user_id }} · {{ entry.minutes }} min · {{ entry.description || entry.project_name }}</summary>
                <pre>{{ JSON.stringify(entry, null, 2) }}</pre>
              </details>
            </li>
          </ul>
        </template>
      </div>
    </NcDialog>
  </section>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { t } from '@nextcloud/l10n'
import { NcButton, NcDialog } from '@nextcloud/vue'
import FormError from './FormError.vue'

const props = defineProps({
  targets: { type: Array, required: true },
  transferOnly: { type: Boolean, default: false },
})
const emit = defineEmits(['transfer-finished'])
const endpoint = generateUrl('/apps/ticky_crm/api/v1/settings/transfers/rules')
const rules = ref([])
const clients = ref([])
const projects = ref([])
const form = reactive({ id: null, client_id: '', project_id: '', target_instance_id: '' })
const busy = ref(false)
const error = ref('')
const transferRule = ref(null)
const transferOpen = ref(false)
const preview = ref(null)
const loadingPreview = ref(false)
const sending = ref(false)
const transferError = ref('')
const transferSuccess = ref('')
const transferErrors = new Set([
  'transfer_preview_changed',
  'transfer_send_token',
  'transfer_send_mapping',
  'transfer_send_rejected',
  'transfer_send_unreachable',
])
const transferButtons = computed(() => transferSuccess.value ? [
  {
    label: t('ticky_crm', 'transfer_done'),
    variant: 'primary',
    callback: finishTransfer,
  },
] : [
  { label: t('ticky_crm', 'transfer_cancel'), disabled: sending.value, callback: () => { transferOpen.value = false } },
  {
    label: t('ticky_crm', 'transfer_send_title'),
    variant: 'primary',
    disabled: sending.value || loadingPreview.value || !preview.value?.entries.length,
    callback: confirmTransfer,
  },
])
const errorKeys = {
  rule_duplicate: 'transfer_rule_duplicate',
  rule_invalid_project: 'transfer_rule_invalid_project',
  rule_invalid_target: 'transfer_rule_invalid_target',
}
const clientProjects = computed(() => {
  const client = clients.value.find(client => String(client.id) === form.client_id)
  return client ? projects.value.filter(project => project.client_uuids.includes(client.uuid)) : []
})
const canSave = computed(() => clientProjects.value.some(project => String(project.id) === form.project_id)
  && props.targets.some(target => target.id === form.target_instance_id))

async function load() {
  const { data } = await axios.get(endpoint)
  rules.value = data.rules
  clients.value = data.clients
  projects.value = data.projects
}

async function run(action, fallback) {
  if (busy.value) return
  busy.value = true
  error.value = ''
  try {
    await action()
  } catch (failure) {
    const code = failure.response?.data?.error
    error.value = t('ticky_crm', Object.hasOwn(errorKeys, code) ? errorKeys[code] : fallback)
  } finally {
    busy.value = false
  }
}

function ruleLabel(rule) {
  const client = clients.value.find(client => String(client.id) === String(rule.client_id))
  const project = projects.value.find(project => String(project.id) === String(rule.project_id))
  const target = props.targets.find(target => target.id === rule.target_instance_id)
  return t('ticky_crm', 'transfer_rule_label', {
    client: client?.name ?? rule.client_id,
    project: project ? `${project.number} · ${project.name}` : rule.project_id,
    target: target?.name ?? rule.target_instance_id,
  })
}

function edit(rule) {
  Object.assign(form, { ...rule, client_id: String(rule.client_id), project_id: String(rule.project_id) })
  error.value = ''
}

function reset() {
  Object.assign(form, { id: null, client_id: '', project_id: '', target_instance_id: '' })
}

function save() {
  return run(async () => {
    const { id, client_id, project_id, target_instance_id } = form
    const data = { client_id: Number(client_id), project_id: Number(project_id), target_instance_id }
    if (id) {
      await axios.put(`${endpoint}/${id}`, data)
    } else {
      await axios.post(endpoint, data)
    }
    reset()
    await load()
  }, 'transfer_rule_save_error')
}

function remove(rule) {
  if (!window.confirm(t('ticky_crm', 'transfer_rule_confirm_remove'))) return
  return run(async () => {
    await axios.delete(`${endpoint}/${rule.id}`)
    if (form.id === rule.id) reset()
    await load()
  }, 'transfer_rule_remove_error')
}

async function openTransfer(rule) {
  if (loadingPreview.value || sending.value) return
  transferRule.value = rule
  transferOpen.value = true
  transferSuccess.value = ''
  transferError.value = ''
  preview.value = null
  loadingPreview.value = true
  try {
    const { data } = await axios.get(`${endpoint}/${rule.id}/preview`)
    preview.value = data
  } catch {
    transferError.value = t('ticky_crm', 'transfer_preview_error')
  } finally {
    loadingPreview.value = false
  }
}

async function confirmTransfer() {
  if (sending.value || transferSuccess.value || !preview.value?.entries.length) return false
  sending.value = true
  transferError.value = ''
  try {
    const { data } = await axios.post(`${endpoint}/${transferRule.value.id}/transfer`, {
      fingerprint: preview.value.fingerprint,
    })
    transferSuccess.value = data.pending
      ? t('ticky_crm', 'transfer_send_queued', { count: data.sent, pending: data.pending, target: preview.value.target })
      : t('ticky_crm', 'transfer_send_success', { count: data.sent, target: preview.value.target })
  } catch (failure) {
    const code = failure.response?.data?.error
    transferError.value = t('ticky_crm', transferErrors.has(code) ? code : 'transfer_send_rejected')
    if (code === 'transfer_preview_changed') preview.value = null
  } finally {
    sending.value = false
  }
  return false
}

function finishTransfer() {
  transferOpen.value = false
  emit('transfer-finished')
}

onMounted(() => run(load, 'settings_error_load'))
</script>

<style scoped>
.export-rules, .rule-form, .rule-form label { display: grid; gap: 8px; }
.rules li, .rule-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.rules li { justify-content: space-between; padding-block: 4px; }
.rule-form select { width: 100%; }
.transfer-preview { display: grid; gap: 12px; }
.transfer-entries { max-height: 45vh; overflow: auto; }
.transfer-entries li { padding-block: 4px; }
.transfer-entries summary, .transfer-entries pre { white-space: pre-wrap; overflow-wrap: anywhere; }
.rule-error {
  color: var(--color-main-text);
  border-inline-start: 4px solid var(--color-error);
  padding-inline-start: 8px;
  font-weight: 600;
}
</style>
