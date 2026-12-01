<template>
  <div class="transfer-settings" :aria-busy="busy">
    <section>
      <h3>{{ t('ticky_crm', 'transfer_sources') }}</h3>
      <ul class="connections">
        <li v-for="source in sources" :key="source.id">
          <span>{{ source.name }} <small v-if="!source.active">({{ t('ticky_crm', 'transfer_revoked') }})</small></span>
          <div class="actions">
            <NcButton :disabled="busy" @click="changeSource(source, 'rotate')">
              {{ t('ticky_crm', 'transfer_rotate') }}
            </NcButton>
            <NcButton v-if="source.active" :disabled="busy" @click="changeSource(source, 'revoke')">
              {{ t('ticky_crm', 'transfer_revoke') }}
            </NcButton>
          </div>
        </li>
      </ul>
      <form class="connection-form" @submit.prevent="createSource">
        <label>
          {{ t('ticky_crm', 'transfer_source_name') }}
          <input v-model.trim="sourceName" required maxlength="120">
        </label>
        <NcButton type="submit" :disabled="busy">
          {{ t('ticky_crm', 'transfer_add_source') }}
        </NcButton>
      </form>
      <div v-if="issuedToken" class="connection-form">
        <label>
          {{ t('ticky_crm', 'transfer_token_once') }}
          <input :value="issuedToken" readonly @focus="$event.target.select()">
        </label>
        <NcButton :disabled="busy" @click="issuedToken = ''">
          {{ t('ticky_crm', 'transfer_hide') }}
        </NcButton>
      </div>
    </section>
    <section>
      <h3>{{ t('ticky_crm', 'transfer_targets') }}</h3>
      <ul class="connections">
        <li v-for="target in targets" :key="target.id">
          <span>{{ target.name }} <small>{{ target.base_url }}</small></span>
          <div class="actions">
            <NcButton :disabled="busy" @click="testTarget(target)">
              {{ t('ticky_crm', 'transfer_test') }}
            </NcButton>
            <NcButton :disabled="busy" @click="editTarget(target)">
              {{ t('ticky_crm', 'transfer_edit') }}
            </NcButton>
          </div>
        </li>
      </ul>
      <form class="connection-form" @submit.prevent="saveTarget">
        <label>
          {{ t('ticky_crm', 'transfer_target_name') }}
          <input v-model.trim="targetForm.name" required maxlength="120">
        </label>
        <label>
          {{ t('ticky_crm', 'transfer_url') }}
          <input
            v-model.trim="targetForm.base_url"
            type="url"
            placeholder="https://"
            required
            maxlength="2048"
          >
        </label>
        <label>
          {{ t('ticky_crm', 'transfer_token') }}
          <input
            v-model.trim="targetForm.token"
            type="password"
            autocomplete="new-password"
            required
            maxlength="64"
          >
        </label>
        <div class="actions">
          <NcButton type="submit" :disabled="busy">
            {{ t('ticky_crm', targetForm.id ? 'settings_save' : 'transfer_add_target') }}
          </NcButton>
          <NcButton v-if="targetForm.id" :disabled="busy" @click="resetTarget">
            {{ t('ticky_crm', 'transfer_cancel') }}
          </NcButton>
        </div>
      </form>
    </section>
    <p v-if="error" class="transfer-feedback transfer-error" role="alert">
      {{ error }}
    </p>
    <p v-if="testResult" class="transfer-feedback" role="status">
      {{ testResult }}
    </p>
    <ExportRuleSettings :targets="targets" />
  </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { t } from '@nextcloud/l10n'
import { NcButton } from '@nextcloud/vue'
import ExportRuleSettings from './ExportRuleSettings.vue'

const endpoint = generateUrl('/apps/ticky_crm/api/v1/settings/transfers')
const sources = ref([])
const targets = ref([])
const sourceName = ref('')
const issuedToken = ref('')
const targetForm = reactive({ id: null, name: '', base_url: '', token: '' })
const busy = ref(false)
const error = ref('')
const testResult = ref('')
const testErrors = {
  target_missing: 'transfer_test_missing',
  local_target_blocked: 'transfer_test_local',
  target_unreachable: 'transfer_test_unreachable',
  target_token_invalid: 'transfer_test_token',
  target_rate_limited: 'transfer_test_rate_limit',
  target_invalid_response: 'transfer_test_invalid_response',
}

async function load() {
  const { data } = await axios.get(endpoint)
  sources.value = data.sources
  targets.value = data.targets
}

async function run(action, errorKey) {
  if (busy.value) return
  busy.value = true
  error.value = ''
  testResult.value = ''
  try {
    await action()
  } catch (failure) {
    const code = failure.response?.data?.error
    const message = errorKey === 'transfer_test_error' && Object.hasOwn(testErrors, code) ? testErrors[code] : errorKey
    error.value = t('ticky_crm', message)
  } finally {
    busy.value = false
  }
}

function createSource() {
  return run(async () => {
    const { data } = await axios.post(`${endpoint}/sources`, { name: sourceName.value })
    sourceName.value = ''
    issuedToken.value = data.token
    await load()
  }, 'transfer_save_error')
}

function changeSource(source, action) {
  if (!window.confirm(t('ticky_crm', 'transfer_confirm_change'))) return
  return run(async () => {
    const { data } = await axios.post(`${endpoint}/sources/${encodeURIComponent(source.id)}/${action}`)
    issuedToken.value = data?.token || ''
    await load()
  }, 'transfer_save_error')
}

function editTarget(target) {
  Object.assign(targetForm, { ...target, token: '' })
}

function testTarget(target) {
  return run(async () => {
    const { data } = await axios.post(`${endpoint}/targets/${encodeURIComponent(target.id)}/test`)
    testResult.value = t('ticky_crm', 'transfer_test_success', { name: target.name, version: data.version })
  }, 'transfer_test_error')
}

function resetTarget() {
  Object.assign(targetForm, { id: null, name: '', base_url: '', token: '' })
}

function saveTarget() {
  return run(async () => {
    await axios.post(`${endpoint}/targets`, { ...targetForm })
    resetTarget()
    await load()
  }, 'transfer_save_error')
}

onMounted(() => run(load, 'settings_error_load'))
</script>

<style scoped>
.transfer-settings, .connection-form { display: grid; gap: 12px; }
.connections { margin-block: 8px; }
.connections li { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; padding-block: 4px; }
.connections small { display: block; overflow-wrap: anywhere; }
.connection-form label { display: grid; gap: 4px; }
.connection-form input { width: 100%; }
.connection-form > button { justify-self: start; }
.actions { display: flex; flex-wrap: wrap; gap: 8px; }
.transfer-feedback {
  color: var(--color-main-text);
  border: 1px solid currentColor;
  border-radius: var(--border-radius);
  padding: 8px 12px;
  font-weight: 600;
}
.transfer-error { border-inline-start: 4px solid var(--color-error); }
</style>
