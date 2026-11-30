export function toLocalInput(date) {
  return new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 19)
}

export function defaultOffset(value) {
  if (!value) return '+00:00'
  return formatOffset(-new Date(value).getTimezoneOffset())
}

export function inputOffset(instant) {
  if (!instant) return ''
  const date = new Date(instant)
  const local = toLocalInput(date)
  if (new Date(local).getTime() === date.getTime()) return ''
  // The second occurrence during a clock change needs an explicit offset.
  return formatOffset(-date.getTimezoneOffset())
}

function formatOffset(offset) {
  const hours = String(Math.floor(Math.abs(offset) / 60)).padStart(2, '0')
  const minutes = String(Math.abs(offset) % 60).padStart(2, '0')
  return `${offset < 0 ? '-' : '+'}${hours}:${minutes}`
}

export function toIntervalTimestamp(value, offset) {
  if (!value) return null
  const local = value.length === 16 ? `${value}:00` : value
  const date = new Date(local)
  if (!offset && (!Number.isFinite(date.getTime()) || toLocalInput(date) !== local)) return null
  return local + (offset || defaultOffset(local))
}
