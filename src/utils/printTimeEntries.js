const printStyles = `
  @page { size: A4 landscape; margin: 12mm; }
  * { box-sizing: border-box; }
  body { margin: 0; color: #171717; background: #fff; font: 10pt Arial, sans-serif; }
  header { break-inside: avoid; margin-bottom: 6mm; }
  h1 { font-size: 20pt; margin: 0 0 4mm; }
  dl { display: flex; gap: 2mm 7mm; flex-wrap: wrap; margin: 0 0 3mm; }
  dl div { display: flex; gap: 1.5mm; }
  dt { font-weight: bold; }
  dd { margin: 0; overflow-wrap: anywhere; }
  header p { margin: 0; }
  table { width: 100%; table-layout: fixed; border-collapse: collapse; font-size: 9pt; }
  thead { display: table-header-group; }
  tr { break-inside: avoid; }
  th, td { border-bottom: 1px solid #bbb; text-align: left; vertical-align: top; padding: 2mm 1.5mm; overflow-wrap: anywhere; }
  th { border-top: 1px solid #555; border-bottom-color: #555; }
  th:nth-child(1), th:nth-child(2) { width: 13%; }
  th:nth-child(3), th:nth-child(4), th:nth-child(5), th:nth-child(6), th:nth-child(7) { width: 10%; }
  th:nth-child(8) { width: 16%; }
  th:nth-child(9) { width: 8%; }
  td:nth-child(8) { white-space: pre-wrap; }
`

export function printTimeEntries(source, title) {
  const frame = document.createElement('iframe')
  frame.title = title
  frame.style.cssText = 'position:fixed;inset:auto auto 0 0;width:1px;height:1px;opacity:0;border:0;pointer-events:none'
  document.body.append(frame)

  const printWindow = frame.contentWindow
  const printDocument = frame.contentDocument
  if (!printWindow || !printDocument) {
    frame.remove()
    return false
  }

  printDocument.title = title
  printDocument.documentElement.lang = document.documentElement.lang
  const styles = printDocument.createElement('style')
  styles.textContent = printStyles
  printDocument.head.append(styles)
  printDocument.body.append(printDocument.importNode(source, true))
  printWindow.addEventListener('afterprint', () => frame.remove(), { once: true })
  try {
    printWindow.print()
  } catch (error) {
    frame.remove()
    throw error
  }
  return true
}
