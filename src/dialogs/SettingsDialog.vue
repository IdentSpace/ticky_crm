<template>
  <NcAppSettingsDialog
    :open="true"
    :name="t('ticky_crm', 'settings_dialog_title')"
    show-navigation
    no-version
    @update:open="handleOpenChange"
  >
    <NcAppSettingsSection
      id="ticky-access"
      :name="t('ticky_crm', 'settings_title')"
      :description="t('ticky_crm', 'settings_description')"
    >
      <div class="access-settings">
        <p v-if="loading" class="settings-loading" role="status">
          {{ t('ticky_crm', 'settings_loading') }}
        </p>
        <template v-else-if="settingsLoaded">
          <NcSelect
            v-bind="groupSelectConfig"
            v-model="groupSelectConfig.value"
          />
          <NcSelect
            v-bind="userSelectConfig"
            v-model="userSelectConfig.value"
          />

          <div class="settings-actions">
            <NcButton variant="primary" :disabled="saving" @click="handleSave">
              <template #icon>
                <IconCheck :size="16" />
              </template>
              {{ saving ? t('ticky_crm', 'settings_saving') : t('ticky_crm', 'settings_save') }}
            </NcButton>
          </div>
        </template>
        <FormError v-if="error" :message="error" />
      </div>
    </NcAppSettingsSection>
    <NcAppSettingsSection id="ticky-products" :name="t('ticky_crm', 'nav_products')">
      <ProductOptionsSettings />
    </NcAppSettingsSection>
    <NcAppSettingsSection id="ticky-follow-up" :name="t('ticky_crm', 'follow_up_title')">
      <FollowUpSettings />
    </NcAppSettingsSection>
    <NcAppSettingsSection id="ticky-time-entries" :name="t('ticky_crm', 'nav_time_entries')">
      <p class="public-time-link">
        {{ t('ticky_crm', 'public_time_link_label') }}
        <a :href="publicTimeUrl" target="_blank" rel="noopener noreferrer">{{ publicTimeUrl }}</a>
      </p>
      <ActivityTypeSettings />
    </NcAppSettingsSection>
    <NcAppSettingsSection v-if="canManageTransfers" id="ticky-transfers" :name="t('ticky_crm', 'transfer_settings')">
      <TransferSettings />
    </NcAppSettingsSection>
    <NcAppSettingsSection v-if="canManageTransfers" id="ticky-import-queue" :name="t('ticky_crm', 'transfer_pending_title')">
      <ImportQueueSettings />
    </NcAppSettingsSection>
  </NcAppSettingsDialog>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { t } from '@nextcloud/l10n'
import { NcAppSettingsDialog, NcAppSettingsSection, NcButton, NcSelect } from '@nextcloud/vue'
import IconCheck from 'vue-material-design-icons/Check.vue'
import FollowUpSettings from '../components/FollowUpSettings.vue'
import ProductOptionsSettings from '../components/ProductOptionsSettings.vue'
import ActivityTypeSettings from '../components/ActivityTypeSettings.vue'
import TransferSettings from '../components/TransferSettings.vue'
import ImportQueueSettings from '../components/ImportQueueSettings.vue'
import FormError from '../components/FormError.vue'

const emit = defineEmits(['close'])
const canManageTransfers = ref(false)
const publicTimeUrl = new URL(generateUrl('/apps/ticky_crm/zeiterfassung'), window.location.origin).href

const loading = ref(false)
const settingsLoaded = ref(false)
const saving  = ref(false)
const error   = ref('')

const groupSelectConfig = reactive({
  inputLabel:    t('ticky_crm', 'settings_groups_label'),
  multiple:      true,
  closeOnSelect: false,
  placeholder:   t('ticky_crm', 'settings_groups_placeholder'),
  options:       [],
  value:         [],
})

const userSelectConfig = reactive({
  inputLabel:    t('ticky_crm', 'settings_users_label'),
  multiple:      true,
  closeOnSelect: false,
  placeholder:   t('ticky_crm', 'settings_users_placeholder'),
  options:       [],
  value:         [],
})

function handleOpenChange(open) {
  if (!open) emit('close')
}

const loadSettings = async () => {
  loading.value = true
  error.value   = ''

  try {
    const url      = generateUrl('/apps/ticky_crm/api/v1/settings')
    const response = await axios.get(url)
    const data     = response.data
    canManageTransfers.value = data.can_manage_transfers === true

    groupSelectConfig.options = Object.values(data.all_groups || [])
    userSelectConfig.options  = Object.values(data.all_users  || [])

    groupSelectConfig.value = groupSelectConfig.options.filter(g => (data.allowed_groups || []).includes(g.id))
    userSelectConfig.value  = userSelectConfig.options.filter(u => (data.allowed_users  || []).includes(u.id))
    settingsLoaded.value = true
  } catch (e) {
    error.value = t('ticky_crm', 'settings_error_load')
    console.error(e)
  } finally {
    loading.value = false
  }
}

const handleSave = async () => {
  saving.value = true
  error.value  = ''

  try {
    const url = generateUrl('/apps/ticky_crm/api/v1/settings')
    await axios.post(url, {
      groups: groupSelectConfig.value.map(g => g.id),
      users:  userSelectConfig.value.map(u => u.id),
    })
    emit('close')
  } catch (e) {
    error.value = t('ticky_crm', 'settings_error_save')
    console.error(e)
  } finally {
    saving.value = false
  }
}

onMounted(() => loadSettings())
</script>

<style scoped>
.public-time-link {
  margin-bottom: 16px;
}

.public-time-link a {
  display: block;
  overflow-wrap: anywhere;
  text-decoration: underline;
}

.access-settings {
  display: grid;
  gap: 12px;
  min-width: 0;
}

.settings-actions {
  display: flex;
  justify-content: flex-end;
  padding-top: 4px;
}

.settings-loading {
  color: var(--color-text-maxcontrast);
  font-size: 13px;
  padding: 16px 0;
  text-align: center;
}
</style>
