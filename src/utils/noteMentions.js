const storedMention = /\[@([^\]\r\n]+)\]/g

export function editNoteContent(content, labels = {}) {
  const mentions = []
  let text = ''
  let cursor = 0
  for (const match of content.matchAll(storedMention)) {
    const id = match[1]
    text += content.slice(cursor, match.index)
    const label = Object.hasOwn(labels, id) ? labels[id] : id
    const start = text.length
    text += `@${label}`
    mentions.push({ id, start, end: text.length })
    cursor = match.index + match[0].length
  }
  return { text: text + content.slice(cursor), mentions }
}

export function replaceNoteText(state, start, end, replacement, mentionId = null) {
  const shift = replacement.length - (end - start)
  const mentions = state.mentions.flatMap(mention => {
    if (mention.end <= start) return [mention]
    if (mention.start >= end) {
      return [{ ...mention, start: mention.start + shift, end: mention.end + shift }]
    }
    return []
  })
  if (mentionId !== null) mentions.push({ id: mentionId, start, end: start + replacement.length - 1 })
  return { text: state.text.slice(0, start) + replacement + state.text.slice(end), mentions }
}

export function updateNoteText(state, text, cursor) {
  const previous = state.text
  if (previous === text) return state
  let start = 0
  while (start < cursor && previous[start] === text[start]) start++
  let previousEnd = previous.length
  let end = text.length
  while (end > cursor && previousEnd > start && previous[previousEnd - 1] === text[end - 1]) {
    previousEnd--
    end--
  }
  return replaceNoteText(state, start, previousEnd, text.slice(start, end))
}

export function storeNoteContent(state) {
  const mentions = [...state.mentions].sort((a, b) => a.start - b.start)
  let content = ''
  let cursor = 0
  for (const mention of mentions) {
    content += state.text.slice(cursor, mention.start) + `[@${mention.id}]`
    cursor = mention.end
  }
  return content + state.text.slice(cursor)
}
