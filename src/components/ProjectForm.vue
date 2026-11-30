<template>
  <form ref="form" class="project-form" @submit.prevent="emit('submit')">
    <NcTextField
      v-model="draft.number"
      :label="t('ticky_crm', 'project_number')"
      maxlength="64"
      required
      :disabled="disabled"
    />
    <NcTextField
      v-model="draft.name"
      :label="t('ticky_crm', 'project_name')"
      maxlength="255"
      required
      :disabled="disabled"
    />
    <label class="project-description">
      {{ t('ticky_crm', 'project_description') }}
      <textarea
        v-model="draft.description"
        maxlength="10000"
        rows="3"
        :disabled="disabled"
      />
    </label>
    <NcSelect
      v-model="draft.clients"
      :options="clientOptions"
      :input-label="t('ticky_crm', 'nav_clients')"
      :placeholder="t('ticky_crm', 'project_select_clients')"
      :disabled="disabled"
      label="label"
      multiple
    />
    <slot />
  </form>
</template>

<script setup>
import { ref } from 'vue'
import { t } from '@nextcloud/l10n'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'

defineProps({
  clientOptions: { type: Array, required: true },
  disabled: { type: Boolean, default: false },
})
const draft = defineModel({ type: Object, required: true })
const emit = defineEmits(['submit'])
const form = ref(null)

defineExpose({ validate: () => form.value.reportValidity() })
</script>

<style scoped>
.project-form,
.project-description {
  display: grid;
  gap: 12px;
}

.project-description {
  gap: 6px;
}

.project-description textarea {
  width: 100%;
}
</style>
