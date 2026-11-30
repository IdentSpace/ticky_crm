import { ref } from 'vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { sortByName } from '../utils/sortByName'

const url = generateUrl('/apps/ticky_crm/api/v1/activity-types')
export const activityTypes = ref([])
export const timeKinds = ref([])
const kindsUrl = generateUrl('/apps/ticky_crm/api/v1/time-kinds')
const standardKindIds = ['attendance', 'activity', 'break']

export async function loadActivityTypes() {
  const { data } = await axios.get(url)
  activityTypes.value = sortByName(data.types)
  const byId = new Map(data.kinds.map(kind => [kind.id, kind]))
  timeKinds.value = [
    ...standardKindIds.map(id => byId.get(id)).filter(Boolean),
    ...sortByName(data.kinds.filter(kind => !standardKindIds.includes(kind.id))),
  ]
  return data.can_manage
}

export async function createActivityType(name, kindId) {
  const { data } = await axios.post(url, { name, kind_id: kindId })
  activityTypes.value = sortByName([...activityTypes.value.filter(type => type.id !== data.id), data])
}

export async function saveTimeKind(name, baseKind, id) {
  const { data } = id
    ? await axios.put(`${kindsUrl}/${encodeURIComponent(id)}`, { name })
    : await axios.post(kindsUrl, { name, base_kind: baseKind })
  const index = timeKinds.value.findIndex(kind => kind.id === data.id)
  if (index === -1) timeKinds.value.push(data)
  else timeKinds.value[index] = data
}
