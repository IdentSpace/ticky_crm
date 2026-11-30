<template>
  <section class="activity-type-settings">
    <h3>{{ t('ticky_crm', 'time_kinds') }}</h3>
    <p v-if="loading" role="status">
      {{ t('ticky_crm', 'settings_loading') }}
    </p>
    <FormError v-if="error" :message="error" />
    <NcButton v-if="loadFailed" @click="load">
      {{ t('ticky_crm', 'time_retry') }}
    </NcButton>
    <ul v-if="!loading && !loadFailed">
      <li v-for="kind in timeKinds" :key="kind.id" class="kind-row">
        <span>{{ kindLabel(kind) }} <small v-if="kind.name">({{ baseLabel(kind.base_kind) }})</small></span>
        <NcButton v-if="canManage" :disabled="saving" @click="editKind(kind)">
          {{ t('ticky_crm', 'time_edit') }}
        </NcButton>
      </li>
    </ul>
    <form v-if="canManage" @submit.prevent="saveKind">
      <NcTextField
        v-model.trim="kindName"
        :label="t('ticky_crm', 'time_kind_name')"
        maxlength="120"
        required
        :disabled="saving"
      />
      <label v-if="!editingKind">
        {{ t('ticky_crm', 'time_kind_base') }}
        <select v-model="baseKind" :disabled="saving">
          <option v-for="base in bases" :key="base" :value="base">{{ baseLabel(base) }}</option>
        </select>
      </label>
      <NcButton type="submit" variant="primary" :disabled="saving || !kindName">
        {{ t('ticky_crm', editingKind ? 'time_save' : 'time_kind_add') }}
      </NcButton>
      <NcButton v-if="editingKind" :disabled="saving" @click="resetKind">
        {{ t('ticky_crm', 'time_cancel') }}
      </NcButton>
    </form>
    <h3 v-if="!loading && !loadFailed">
      {{ t('ticky_crm', 'time_categories') }}
    </h3>
    <ul v-if="activityTypes.length">
      <li v-for="type in activityTypes" :key="type.id">
        {{ type.name }} <small>({{ categoryKindLabel(type.kind_id) }})</small>
      </li>
    </ul>
    <p v-else-if="!loading && !loadFailed">
      {{ t('ticky_crm', 'activity_type_empty') }}
    </p>
    <form v-if="canManage" @submit.prevent="add">
      <NcTextField
        v-model.trim="name"
        :label="t('ticky_crm', 'time_category_name')"
        maxlength="120"
        required
        :disabled="saving"
      />
      <label>
        {{ t('ticky_crm', 'time_kind') }}
        <select v-model="categoryKind" :disabled="saving">
          <option v-for="kind in timeKinds" :key="kind.id" :value="kind.id">{{ kindLabel(kind) }}</option>
        </select>
      </label>
      <NcButton type="submit" variant="primary" :disabled="saving || !name">
        {{ t('ticky_crm', 'activity_type_add') }}
      </NcButton>
    </form>
  </section>
</template>

<script setup>
import { onMounted, ref } from 'vue'
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import FormError from './FormError.vue'
import { activityTypes, createActivityType, loadActivityTypes, saveTimeKind, timeKinds } from '../services/activityTypeService'

const name = ref('')
const kindName = ref('')
const editingKind = ref(null)
const baseKind = ref('activity')
const categoryKind = ref('activity')
const bases = ['attendance', 'activity', 'break']
const canManage = ref(false)
const loading = ref(true)
const loadFailed = ref(false)
const saving = ref(false)
const error = ref('')
const baseLabel = base => t('ticky_crm', 'time_kind_' + base)
const kindLabel = kind => kind.name ?? baseLabel(kind.base_kind)
const categoryKindLabel = id => {
  const kind = timeKinds.value.find(kind => kind.id === id)
  return kind ? kindLabel(kind) : id
}

function editKind(kind) {
  editingKind.value = kind.id
  kindName.value = kindLabel(kind)
  error.value = ''
}

function resetKind() {
  editingKind.value = null
  kindName.value = ''
  baseKind.value = 'activity'
}

async function saveKind() {
  if (!kindName.value.trim() || saving.value) return
  saving.value = true
  error.value = ''
  try {
    await saveTimeKind(kindName.value, baseKind.value, editingKind.value)
    resetKind()
  } catch (cause) {
    const key = cause.response?.data?.error
    error.value = t('ticky_crm', ['time_kind_invalid', 'time_kind_duplicate'].includes(key) ? key : 'settings_error_save')
  } finally {
    saving.value = false
  }
}

async function load() {
  loading.value = true
  loadFailed.value = false
  error.value = ''
  try {
    canManage.value = await loadActivityTypes()
  } catch {
    loadFailed.value = true
    error.value = t('ticky_crm', 'settings_error_load')
  } finally {
    loading.value = false
  }
}

async function add() {
  const value = name.value.trim()
  if (!value || saving.value) return
  saving.value = true
  error.value = ''
  try {
    await createActivityType(value, categoryKind.value)
    name.value = ''
  } catch (cause) {
    const key = cause.response?.data?.error
    error.value = t('ticky_crm', ['activity_type_duplicate', 'activity_type_invalid', 'time_kind_invalid'].includes(key) ? key : 'settings_error_save')
  } finally {
    saving.value = false
  }
}

onMounted(load)
</script>

<style scoped>
.activity-type-settings {
  display: grid;
  gap: 12px;
}

.activity-type-settings li {
  border-bottom: 1px solid var(--color-border);
  padding: 8px 0;
  overflow-wrap: anywhere;
}

.activity-type-settings form {
  display: flex;
  flex-wrap: wrap;
  align-items: end;
  gap: 8px;
}

.kind-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 8px;
}

.activity-type-settings label {
  display: grid;
  gap: 4px;
}
</style>
