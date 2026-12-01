<template>
  <form ref="form" class="time-entry-form" @submit.prevent="$emit('submit')">
    <label>
      {{ t('ticky_crm', 'time_kind') }}
      <select v-model="selectedKind" :disabled="disabled">
        <option v-for="kind in timeKinds" :key="kind.id" :value="kind.id">
          {{ kind.name ?? t('ticky_crm', 'time_kind_' + kind.base_kind) }}
        </option>
      </select>
    </label>
    <label v-if="categories.length">
      {{ t('ticky_crm', 'time_category') }}
      <select v-model="draft.activity_type_id" :disabled="disabled">
        <option :value="null">{{ t('ticky_crm', 'time_category_none') }}</option>
        <option v-for="category in categories" :key="category.id" :value="category.id">{{ category.name }}</option>
      </select>
    </label>
    <NcSelect
      v-if="clientOptions"
      :model-value="draft.client"
      :options="clientOptions"
      :input-label="t('ticky_crm', 'time_select_client')"
      :disabled="disabled"
      label="label"
      @update:model-value="changeClient"
    />
    <NcSelect
      v-model="draft.project"
      :options="projects"
      :input-label="t('ticky_crm', 'time_project')"
      :disabled="disabled || !draft.client"
      label="label"
    />
    <p v-if="draft.id && !draft.started_at">
      {{ t('ticky_crm', 'time_legacy_interval') }}
    </p>
    <p>{{ t('ticky_crm', 'time_input_zone', { zone: browserZone }) }}</p>
    <label v-for="field in intervalFields" :key="field">
      {{ t('ticky_crm', 'time_' + field) }}
      <input
        v-model="draft[field]"
        type="datetime-local"
        step="1"
        :required="!(draft.id && !draft.started_at && !draft.ended_at)"
        :disabled="disabled"
        @input="draft[field + '_offset'] = ''"
      >
    </label>
    <label>
      {{ t('ticky_crm', 'time_zone') }}
      <input
        v-model.trim="draft.time_zone"
        maxlength="64"
        required
        :disabled="disabled"
      >
    </label>
    <label>
      {{ t('ticky_crm', 'time_description') }}
      <textarea
        v-model.trim="draft.description"
        rows="3"
        maxlength="255"
        :disabled="disabled"
      />
    </label>
    <slot />
  </form>
</template>

<script setup>
import { computed, ref } from 'vue'
import { t } from '@nextcloud/l10n'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import { activityTypes, timeKinds } from '../services/activityTypeService'

const props = defineProps({
  clientOptions: { type: Array, default: null },
  projectOptions: { type: Array, required: true },
  disabled: { type: Boolean, default: false },
})
defineEmits(['submit'])
const draft = defineModel({ type: Object, required: true })
const form = ref(null)
const selectedKind = computed({
  get: () => draft.value.kind_id ?? draft.value.kind,
  set: value => {
    const kind = timeKinds.value.find(kind => kind.id === value)
    if (kind) {
      draft.value = { ...draft.value, kind: kind.base_kind, kind_id: kind.id, activity_type_id: null }
    }
  },
})
const categories = computed(() => activityTypes.value.filter(category => category.kind_id === selectedKind.value))
const intervalFields = ['start', 'end']
const browserZone = Intl.DateTimeFormat().resolvedOptions().timeZone
const projects = computed(() => props.projectOptions.filter(project => project.client_uuids.includes(draft.value.client?.uuid)))

function changeClient(client) {
  draft.value = { ...draft.value, client, project: null }
}

defineExpose({ validate: () => form.value.reportValidity() })
</script>

<style scoped>
.time-entry-form,
.time-entry-form label {
  display: grid;
  gap: 6px;
}

.time-entry-form {
  gap: 12px;
}

.time-entry-form input,
.time-entry-form textarea {
  width: 100%;
}

.time-entry-form textarea {
  resize: vertical;
}

</style>
