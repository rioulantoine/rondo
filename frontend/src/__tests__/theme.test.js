import { describe, it, expect } from 'vitest'
import { derive, contrast, PRESETS } from '../theme'

describe('couleurs du restaurant', () => {
  it('assombrit une couleur trop claire pour garder le texte blanc lisible', () => {
    const t = derive({ primary: '#FFD54F' })
    expect(contrast(t.vars['--sea-deep'], '#FFFFFF')).toBeGreaterThanOrEqual(4.5)
    expect(t.note).not.toBe('')
  })
  it('garde telle quelle une couleur déjà lisible', () => {
    expect(derive({ primary: '#1d4e89' }).vars['--sea-deep']).toBe('#1D4E89')
    expect(derive({ primary: '#1D4E89' }).note).toBe('')
  })
  it('les 11 palettes de la v1 restent lisibles', () => {
    for (const p of PRESETS) expect(contrast(derive(p).vars['--sea-deep'], '#FFFFFF')).toBeGreaterThanOrEqual(4.5)
  })
})
