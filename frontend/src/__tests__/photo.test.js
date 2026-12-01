import { describe, it, expect } from 'vitest'
import { toneFor, AVATAR_TONES } from '../photo'

// contraste WCAG entre deux couleurs hexadécimales
const lum = (hex) => {
  const [r, g, b] = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255).map((c) => (c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4))
  return 0.2126 * r + 0.7152 * g + 0.0722 * b
}
const contrast = (a, b) => (Math.max(lum(a), lum(b)) + 0.05) / (Math.min(lum(a), lum(b)) + 0.05)

describe('avatars', () => {
  it('donne toujours la même couleur à la même personne', () => {
    expect(toneFor('Léa Martin')).toBe(toneFor('Léa Martin'))
    expect(AVATAR_TONES).toContain(toneFor(''))
  })
  it('garde des initiales lisibles sur chaque fond', () => {
    for (const [bg, fg] of AVATAR_TONES) expect(contrast(bg, fg)).toBeGreaterThanOrEqual(4.5)
  })
})
