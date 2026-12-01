// Export des créneaux vers les agendas : fichier .ics (Apple, Outlook, Google) et lien Google Agenda.
// Heures locales de Paris, déclarées avec TZID pour que l'agenda les place correctement.

const SPACES = { cuisine: 'Cuisine', salle: 'Salle', bar: 'Bar' }
const stamp = (date, hm) => `${date.replaceAll('-', '')}T${hm.replace(':', '')}00`

/** Date et heure de fin, au lendemain si le créneau passe minuit. */
function endOf(s) {
  if (s.end > s.start) return stamp(s.date, s.end)
  const d = new Date(`${s.date}T12:00:00Z`)
  d.setUTCDate(d.getUTCDate() + 1)
  return stamp(d.toISOString().slice(0, 10), s.end)
}

const title = (s, resto) => `Service ${resto}${s.space ? ` (${SPACES[s.space] || s.space})` : ''}`
const esc = (t) => String(t).replace(/[\\,;]/g, (c) => `\\${c}`).replace(/\n/g, '\\n')

export function buildIcs(shifts, resto) {
  const lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Rondo//Planning//FR', 'CALSCALE:GREGORIAN']
  for (const s of shifts) {
    lines.push(
      'BEGIN:VEVENT',
      `UID:${s.id}@rondo`,
      `DTSTAMP:${new Date().toISOString().replace(/[-:]/g, '').slice(0, 15)}Z`,
      `DTSTART;TZID=Europe/Paris:${stamp(s.date, s.start)}`,
      `DTEND;TZID=Europe/Paris:${endOf(s)}`,
      `SUMMARY:${esc(title(s, resto))}`,
      ...(s.note ? [`DESCRIPTION:${esc(s.note)}`] : []),
      'END:VEVENT',
    )
  }
  lines.push('END:VCALENDAR')
  return lines.join('\r\n') + '\r\n'
}

export function googleLink(s, resto) {
  const p = new URLSearchParams({ action: 'TEMPLATE', text: title(s, resto), dates: `${stamp(s.date, s.start)}/${endOf(s)}`, ctz: 'Europe/Paris' })
  if (s.note) p.set('details', s.note)
  return `https://calendar.google.com/calendar/render?${p}`
}

export function downloadIcs(shifts, resto) {
  const a = document.createElement('a')
  a.href = URL.createObjectURL(new Blob([buildIcs(shifts, resto)], { type: 'text/calendar' }))
  a.download = 'planning-rondo.ics'
  a.click()
  setTimeout(() => URL.revokeObjectURL(a.href), 1000)
}
