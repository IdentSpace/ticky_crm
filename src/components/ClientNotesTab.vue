<template>
  <div class="ticky-client-notes">
    <form class="ticky-note-form" @submit.prevent="handleCreate">
      <input
        v-model="newNote.title"
        :disabled="saving"
        type="text"
        :placeholder="t('ticky_crm', 'note_title_placeholder')"
        class="ticky-input"
      >

      <select v-model="newNote.type" class="ticky-input" :disabled="saving">
        <option value="note">
          📝 {{ t('ticky_crm', 'note_type_note') }}
        </option>
        <option value="phone">
          📞 {{ t('ticky_crm', 'note_type_phone') }}
        </option>
        <option value="meeting">
          🤝 {{ t('ticky_crm', 'note_type_meeting') }}
        </option>
      </select>

      <div class="ticky-textarea-wrapper">
        <textarea
          ref="newNoteTextarea"
          v-model="newNote.content"
          :disabled="saving"
          :placeholder="t('ticky_crm', 'note_content_placeholder')"
          required
          rows="4"
          class="ticky-textarea"
          @input="(e) => checkForMention(e, 'new')"
          @keyup.esc="closeMentionDropdown"
        />

        <div v-if="showMentionDropdown && activeMentionTarget === 'new'" class="ticky-mention-dropdown">
          <div v-if="isSearchingUsers" class="ticky-mention-loading">
            {{ t('ticky_crm', 'mention_searching') }}
          </div>
          <div v-else-if="mentionSearchFailed" class="ticky-mention-empty">
            {{ t('ticky_crm', 'mention_search_error') }}
          </div>
          <div v-else-if="mentionUsers.length === 0" class="ticky-mention-empty">
            {{ t('ticky_crm', 'mention_empty') }}
          </div>
          <button
            v-for="user in mentionUsers"
            v-else
            :key="user.id"
            type="button"
            class="ticky-mention-item"
            @click.prevent="insertMention(user, 'new')"
          >
            <strong>{{ user.label }}</strong> <small>({{ user.id }})</small>
          </button>
        </div>
      </div>

      <ContactStatusUpdate :key="contactUpdateKey" v-model="contactOptions" :disabled="saving" />
      <FormError v-if="createError" :message="createError" />

      <div class="ticky-form-actions">
        <button type="submit" class="primary" :disabled="loading || saving || !newNote.content.trim()">
          {{ t('ticky_crm', 'note_save') }}
        </button>
      </div>
    </form>

    <hr class="ticky-separator">

    <div v-if="loading && notes.length === 0" class="ticky-state-message">
      {{ t('ticky_crm', 'note_loading') }}
    </div>

    <div v-else-if="notes.length === 0" class="ticky-state-message">
      {{ t('ticky_crm', 'note_empty_state') }}
    </div>

    <div v-else class="ticky-notes-list">
      <div
        v-for="note in notes"
        :id="`ticky-note-${note.id}`"
        :key="note.id"
        class="ticky-note-item"
        :class="['type-' + note.type, { 'ticky-note-focused': String(note.id) === focusedNoteId }]"
      >
        <div class="ticky-note-header">
          <span class="ticky-note-icon">{{ getTypeIcon(note.type) }}</span>
          <strong class="ticky-note-title">
            {{ note.title || t('ticky_crm', 'note_type_default') }}
          </strong>
          <span class="ticky-note-meta">
            {{ formatUser(note.user_id) }} • {{ formatDate(note.created_at) }}
          </span>
        </div>

        <div class="ticky-note-body">
          <div v-if="editingId === note.id" class="ticky-edit-mode">
            <div class="ticky-textarea-wrapper">
              <textarea
                :ref="el => { if (el) editNoteTextareaEl = el }"
                v-model="editData.content"
                class="ticky-textarea"
                rows="3"
                @input="(e) => checkForMention(e, 'edit')"
                @keyup.esc="closeMentionDropdown"
              />

              <div v-if="showMentionDropdown && activeMentionTarget === 'edit'" class="ticky-mention-dropdown">
                <div v-if="isSearchingUsers" class="ticky-mention-loading">
                  {{ t('ticky_crm', 'mention_searching') }}
                </div>
                <div v-else-if="mentionSearchFailed" class="ticky-mention-empty">
                  {{ t('ticky_crm', 'mention_search_error') }}
                </div>
                <div v-else-if="mentionUsers.length === 0" class="ticky-mention-empty">
                  {{ t('ticky_crm', 'mention_empty') }}
                </div>
                <button
                  v-for="user in mentionUsers"
                  v-else
                  :key="user.id"
                  type="button"
                  class="ticky-mention-item"
                  @click.prevent="insertMention(user, 'edit')"
                >
                  <strong>{{ user.label }}</strong> <small>({{ user.id }})</small>
                </button>
              </div>
            </div>

            <div class="ticky-edit-actions">
              <button class="primary" @click="handleUpdate(note.id)">
                {{ t('ticky_crm', 'note_edit_ok') }}
              </button>
              <button @click="cancelEdit">
                {{ t('ticky_crm', 'client_cancel') }}
              </button>
            </div>
          </div>
          <!-- eslint-disable-next-line -->
          <p v-else class="ticky-note-text" v-html="safeMentions(renderMentions(note))" />
        </div>

        <div v-if="editingId !== note.id" class="ticky-context-menu">
          <button
            class="ticky-menu-trigger"
            :title="t('ticky_crm', 'note_options')"
            @click.stop="toggleMenu(note.id)"
          >
            ⋮
          </button>

          <div v-if="activeMenuId === note.id" class="ticky-dropdown">
            <button @click.stop="startEdit(note)">
              ✏️ {{ t('ticky_crm', 'note_edit') }}
            </button>
            <button class="ticky-text-danger" @click.stop="handleDelete(note.id)">
              🗑️ {{ t('ticky_crm', 'note_delete') }}
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, reactive, watch, onMounted, onUnmounted, nextTick } from 'vue'
import axios from '@nextcloud/axios'
import DOMPurify from 'dompurify'
import { generateUrl } from '@nextcloud/router'
import ContactStatusUpdate from './ContactStatusUpdate.vue'
import FormError from './FormError.vue'
import { newContactUpdate, contactUpdatePayload } from '../utils/contactUpdate.js'
import { editNoteContent, replaceNoteText, storeNoteContent, updateNoteText } from '../utils/noteMentions.js'
import { t } from '@nextcloud/l10n' // Native Nextcloud Lokalisierung importieren

const props = defineProps({
  clientId: {
    type: Number,
    required: true
  },
  focusedNoteId: { type: String, default: null },
})

const emit = defineEmits(['client-updated'])
const contactOptions = ref(newContactUpdate())
const contactUpdateKey = ref(0)
const saving = ref(false)
const createError = ref('')
const resetContactOptions = () => {
  contactOptions.value = newContactUpdate()
  contactUpdateKey.value++
}
const notes = ref([])
const loading = ref(false)
const activeMenuId = ref(null)
const showMentionDropdown = ref(false)
const activeMentionTarget = ref(null)
const isSearchingUsers = ref(false)
const mentionSearchFailed = ref(false)
const mentionUsers = ref([])
const newNoteTextarea = ref(null)

let editNoteTextareaEl = null
let mentionSearchTimer
let mentionRequest = 0
const editorMentions = { new: editNoteContent(''), edit: editNoteContent('') }

const newNote = reactive({ title: '', content: '', type: 'note' })
const editingId = ref(null)
const editData = reactive({ title: '', content: '', type: 'note' })

const getTextareaEl = (target) => {
  return target === 'new' ? newNoteTextarea.value : editNoteTextareaEl
}

const fetchNotes = async () => {
  if (!props.clientId) return
  loading.value = true
  try {
    const url = generateUrl(`/apps/ticky_crm/api/v1/clients/${props.clientId}/notes`)
    const response = await axios.get(url)
    notes.value = response.data
  } catch (error) {
    console.error('Fehler beim Laden der Notizen:', error)
  } finally {
    loading.value = false
  }
}

watch(() => props.clientId, () => {
  newNote.title = ''
  newNote.content = ''
  editorMentions.new = editNoteContent('')
  newNote.type = 'note'
  createError.value = ''
  resetContactOptions()
  fetchNotes()
}, { immediate: true })

watch([notes, () => props.focusedNoteId], () => {
  if (props.focusedNoteId) {
    document.getElementById(`ticky-note-${props.focusedNoteId}`)?.scrollIntoView({ block: 'nearest' })
  }
}, { flush: 'post' })

const handleCreate = async () => {
  if (saving.value || !newNote.content.trim()) return
  saving.value = true
  createError.value = ''
  const clientId = props.clientId
  try {
    const url = generateUrl(`/apps/ticky_crm/api/v1/clients/${props.clientId}/notes`)
    const response = await axios.post(url, { ...newNote, content: storeNoteContent(editorMentions.new), contact_update: contactUpdatePayload(contactOptions.value) })
    const { client, ...note } = response.data
    if (client) emit('client-updated', client)
    if (props.clientId !== clientId) return
    notes.value.unshift(note)
    resetContactOptions()
    newNote.title = ''
    newNote.content = ''
    editorMentions.new = editNoteContent('')
    newNote.type = 'note'
    closeMentionDropdown()
  } catch (error) {
    if (props.clientId === clientId) createError.value = t('ticky_crm', 'note_create_error')
    console.error('Fehler beim Erstellen der Notiz:', error)
  } finally {
    saving.value = false
  }
}

const startEdit = (note) => {
  editingId.value = note.id
  Object.assign(editData, note)
  editorMentions.edit = editNoteContent(note.content, note.mention_labels)
  editData.content = editorMentions.edit.text
  closeMenu()
  nextTick(() => {
    editNoteTextareaEl?.focus()
  })
}

const cancelEdit = () => {
  editingId.value = null
  editNoteTextareaEl = null
  closeMentionDropdown()
}

const handleUpdate = async (id) => {
  try {
    const url = generateUrl(`/apps/ticky_crm/api/v1/notes/${id}`)
    const response = await axios.put(url, { ...editData, content: storeNoteContent(editorMentions.edit) })
    const index = notes.value.findIndex(n => n.id === id)
    if (index !== -1) {
      notes.value[index] = response.data
    }
    cancelEdit()
  } catch (error) {
    console.error('Fehler beim Aktualisieren:', error)
  }
}

const handleDelete = async (id) => {
  // Übersetzter JS-Confirm Dialog
  if (!confirm(t('ticky_crm', 'confirm_delete_note'))) return
  try {
    const url = generateUrl(`/apps/ticky_crm/api/v1/notes/${id}`)
    await axios.delete(url)
    notes.value = notes.value.filter(n => n.id !== id)
    closeMenu()
  } catch (error) {
    console.error('Fehler beim Löschen:', error)
  }
}

const toggleMenu = (id) => {
  activeMenuId.value = activeMenuId.value === id ? null : id
}

const closeMenu = () => {
  activeMenuId.value = null
}

const mentionRange = (textarea, target) => {
  const end = textarea.selectionStart
  const match = textarea.value.slice(0, end).match(/(^|\s)@([^@\[\]\r\n]*)$/u)
  if (!match) return null
  const start = match.index + match[1].length
  return editorMentions[target].mentions.some(mention => mention.start <= start && start < mention.end)
    ? null
    : { start, end, search: match[2] }
}

const checkForMention = (event, target) => {
  const textarea = event.target
  editorMentions[target] = updateNoteText(editorMentions[target], textarea.value, textarea.selectionStart)
  const match = mentionRange(textarea, target)
  if (!match) {
    closeMentionDropdown()
    return
  }
  const request = ++mentionRequest
  clearTimeout(mentionSearchTimer)
  activeMentionTarget.value = target
  showMentionDropdown.value = true
  isSearchingUsers.value = true
  mentionSearchFailed.value = false
  mentionUsers.value = []
  mentionSearchTimer = setTimeout(() => fetchNextcloudUsers(match.search, request), 150)
}

const safeMentions = (rawHtml) => {
  return DOMPurify.sanitize(rawHtml, {
    ALLOWED_TAGS: ['span', 'br', 'strong', 'em'], // Erlaube Spans (für Badges) und Zeilenumbrüche
    ALLOWED_ATTR: ['class', 'data-username']      // Erlaube deine Styling-Klassen
  })
}

const fetchNextcloudUsers = async (search, request) => {
  try {
    const url = generateUrl('/apps/ticky_crm/api/v1/notes/mention-users')
    const response = await axios.get(url, { params: { search } })
    if (request === mentionRequest) mentionUsers.value = response.data
  } catch {
    if (request === mentionRequest) mentionSearchFailed.value = true
  } finally {
    if (request === mentionRequest) isSearchingUsers.value = false
  }
}

const insertMention = (user, target) => {
  const textareaEl = getTextareaEl(target)
  if (!textareaEl) return

  const range = mentionRange(textareaEl, target)
  if (!range) return
  const formattedMention = `@${user.label} `
  editorMentions[target] = replaceNoteText(editorMentions[target], range.start, range.end, formattedMention, user.id)
  const newContent = editorMentions[target].text

  if (target === 'new') {
    newNote.content = newContent
  } else {
    editData.content = newContent
  }

  closeMentionDropdown()
  nextTick(() => {
    textareaEl.focus()
    const cursor = range.start + formattedMention.length
    textareaEl.setSelectionRange(cursor, cursor)
  })
}

const closeMentionDropdown = () => {
  mentionRequest++
  clearTimeout(mentionSearchTimer)
  isSearchingUsers.value = false
  showMentionDropdown.value = false
  activeMentionTarget.value = null
  mentionUsers.value = []
}

const escapeMentionText = text => text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')

const renderMentions = ({ content, mention_labels: labels = {} }) => {
  if (!content) return ''
  return content.split(/(\[@[^\]\r\n]+\])/g).map((part, index) => {
    if (index % 2 === 0) return escapeMentionText(part)
    const id = part.slice(2, -1)
    const label = Object.hasOwn(labels, id) ? labels[id] : id
    return `<span class="ticky-mention-badge">@${escapeMentionText(label)}</span>`
  }).join('')
}

const getTypeIcon = (type) => {
  const icons = { note: '📝', phone: '📞', meeting: '🤝' }
  return icons[type] || '📄'
}

const formatDate = (dateString) => {
  if (!dateString) return ''
  return new Date(dateString).toLocaleString([], {
    day: '2-digit', month: '2-digit', year: 'numeric',
    hour: '2-digit', minute: '2-digit'
  })
}

const formatUser = (userId) => userId

onMounted(() => document.addEventListener('click', closeMenu))
onUnmounted(() => {
  document.removeEventListener('click', closeMenu)
  closeMentionDropdown()
})
</script>
<style lang="scss" scoped>
.ticky-client-notes {
  padding: 16px;
  display: flex;
  flex-direction: column;
  gap: 24px;

  .ticky-input,
  .ticky-textarea {
    width: 100%;
    padding: 8px 12px;
    border: 1px solid var(--color-border);
    border-radius: var(--border-radius);
    background-color: var(--color-main-background);
    color: var(--color-main-text);
    box-sizing: border-box;
    font-family: inherit;

    &:focus {
      border-color: var(--color-primary);
      outline: none;
    }
  }

  .ticky-textarea {
    resize: vertical;
  }

  .ticky-note-form {
    display: flex;
    flex-direction: column;
    gap: 12px;
    background-color: var(--color-background-hover);
    padding: 16px;
    border-radius: var(--border-radius-large);

    .ticky-form-actions {
      display: flex;
      justify-content: flex-end;
      margin-top: 4px;
    }
  }

  .ticky-separator {
    border: 0;
    border-top: 1px solid var(--color-border);
    margin: 0;
  }

  .ticky-state-message {
    text-align: center;
    color: var(--color-text-maxcaption);
    padding: 24px 0;
  }

  .ticky-notes-list {
    display: flex;
    flex-direction: column;
    gap: 16px;
  }

  .ticky-note-item {
    position: relative;
    padding: 16px;
    border-left: 4px solid var(--color-primary);
    background-color: var(--color-main-background);
    border-radius: 0 var(--border-radius) var(--border-radius) 0;
    box-shadow: 0 1px 3px rgba(0,0,0,0.05);

    &.type-phone { border-left-color: #3498db; }
    &.type-meeting { border-left-color: #2ecc71; }

    .ticky-note-header {
      display: flex;
      align-items: center;
      gap: 8px;
      margin-bottom: 12px;
      padding-right: 24px;

      .ticky-note-title {
        font-size: 14px;
        color: var(--color-main-text);
      }

      .ticky-note-meta {
        font-size: 12px;
        color: var(--color-text-maxcaption);
        margin-left: auto;
      }
    }

    .ticky-note-text {
      white-space: pre-wrap;
      margin: 0;
      font-size: 13px;
      color: var(--color-text-light);
      line-height: 1.5;
    }

    .ticky-context-menu {
      position: absolute;
      top: 12px;
      right: 8px;

      .ticky-menu-trigger {
        background: transparent;
        border: none;
        color: var(--color-text-maxcaption);
        font-size: 18px;
        padding: 4px 8px;
        cursor: pointer;
        border-radius: var(--border-radius);
        line-height: 1;

        &:hover {
          background-color: var(--color-background-hover);
          color: var(--color-main-text);
        }
      }

      .ticky-dropdown {
        position: absolute;
        top: 100%;
        right: 0;
        background-color: var(--color-main-background);
        border: 1px solid var(--color-border);
        border-radius: var(--border-radius);
        box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        z-index: 100;
        display: flex;
        flex-direction: column;
        min-width: 140px;
        overflow: hidden;

        button {
          background: transparent;
          border: none;
          padding: 10px 16px;
          text-align: left;
          font-size: 13px;
          cursor: pointer;
          color: var(--color-main-text);
          display: flex;
          align-items: center;
          gap: 8px;

          &:hover { background-color: var(--color-background-hover); }
          &.ticky-text-danger { color: var(--color-error); }
        }
      }
    }

    .ticky-edit-mode {
      display: flex;
      flex-direction: column;
      gap: 12px;

      .ticky-edit-actions {
        display: flex;
        gap: 8px;
      }
    }
  }
}

.ticky-textarea-wrapper {
  position: relative;
  width: 100%;
}

.ticky-note-focused {
  outline: 2px solid var(--color-primary-element);
  outline-offset: -2px;
}

.ticky-mention-dropdown {
  position: absolute;
  top: 100%;
  left: 0;
  width: 100%;
  max-height: 200px;
  overflow-y: auto;
  background-color: var(--color-main-background);
  border: 1px solid var(--color-border);
  border-radius: 0 0 var(--border-radius) var(--border-radius);
  box-shadow: 0 4px 10px rgba(0,0,0,0.1);
  z-index: 100;
  display: flex;
  flex-direction: column;

  .ticky-mention-item {
    padding: 10px 12px;
    background: transparent;
    border: none;
    border-bottom: 1px solid var(--color-border);
    text-align: left;
    cursor: pointer;
    color: var(--color-main-text);

    &:last-child { border-bottom: none; }
    &:hover { background-color: var(--color-background-hover); }

    small {
      color: var(--color-text-maxcaption);
      margin-left: 8px;
    }
  }

  .ticky-mention-loading,
  .ticky-mention-empty {
    padding: 12px;
    text-align: center;
    color: var(--color-text-maxcaption);
    font-size: 13px;
  }
}

:deep(.ticky-mention-badge) {
  display: inline-block;
  background-color: var(--color-primary-light);
  color: var(--color-primary-element);
  border-radius: 4px;
  padding: 1px 6px;
  font-size: 12px;
  font-weight: 600;
}
</style>
