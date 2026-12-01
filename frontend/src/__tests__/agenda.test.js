import { describe, it, expect } from 'vitest'
import { buildIcs, googleLink } from '../agenda'

describe('agenda', () => {
  const night = { id: 's1', date: '2026-12-31', start: '19:00', end: '01:00', space: 'bar', note: 'Réveillon, tenue noire' }
  it('écrit un créneau de nuit qui finit le lendemain, en heure de Paris', () => {
    const ics = buildIcs([night], 'Sumo Beach')
    expect(ics).toContain('DTSTART;TZID=Europe/Paris:20261231T190000')
    expect(ics).toContain('DTEND;TZID=Europe/Paris:20270101T010000')
    expect(ics).toContain('SUMMARY:Service Sumo Beach (Bar)')
    expect(ics).toContain('DESCRIPTION:Réveillon\\, tenue noire')
    expect(ics.endsWith('END:VCALENDAR\r\n')).toBe(true)
  })
  it('prépare le lien Google Agenda', () => {
    const u = new URL(googleLink(night, 'Sumo Beach'))
    expect(u.searchParams.get('dates')).toBe('20261231T190000/20270101T010000')
    expect(u.searchParams.get('ctz')).toBe('Europe/Paris')
  })
})
