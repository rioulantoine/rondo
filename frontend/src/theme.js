// Couleurs propres à chaque restaurant (format v1 : { primary, bg, preset }).
// La couleur principale remplace l'encre (--sea-deep) en thème clair ; le thème sombre garde ses propres teintes.

export const PRESETS = [
  { id: 'vert-creme', name: 'Vert et crème', primary: '#123B3A', bg: '#F7F1E6' },
  { id: 'bleu-blanc', name: 'Bleu et blanc', primary: '#1D4E89', bg: '#F4F8FD' },
  { id: 'bleu-creme', name: 'Bleu et crème', primary: '#1F4E79', bg: '#F7F1E6' },
  { id: 'ocean-soleil', name: 'Océan et soleil', primary: '#0B4F6C', bg: '#FFF3CF' },
  { id: 'rose-jaune', name: 'Rose et jaune', primary: '#C2185B', bg: '#FFF4C7' },
  { id: 'corail-creme', name: 'Corail et crème', primary: '#B8442A', bg: '#FFF6EB' },
  { id: 'turquoise-sable', name: 'Turquoise et sable', primary: '#0F766E', bg: '#FFF9F0' },
  { id: 'bordeaux-creme', name: 'Bordeaux et crème', primary: '#6D1F2C', bg: '#F8F1EA' },
  { id: 'violet-lavande', name: 'Violet et lavande', primary: '#4B2A7B', bg: '#F4EFFA' },
  { id: 'orange-creme', name: 'Orange et crème', primary: '#A8430C', bg: '#FBF1DE' },
  { id: 'noir-blanc', name: 'Noir et blanc cassé', primary: '#1F2326', bg: '#F4F2EE' },
]

const rgb = (hex) => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16))
const toHex = (c) => '#' + c.map((v) => Math.round(Math.max(0, Math.min(255, v))).toString(16).padStart(2, '0')).join('').toUpperCase()
const lum = (c) => {
  const [r, g, b] = c.map((v) => v / 255).map((v) => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4))
  return 0.2126 * r + 0.7152 * g + 0.0722 * b
}
export const contrast = (a, b) => (Math.max(lum(rgb(a)), lum(rgb(b))) + 0.05) / (Math.min(lum(rgb(a)), lum(rgb(b))) + 0.05)
const mix = (a, b, t) => toHex(rgb(a).map((v, i) => v + (rgb(b)[i] - v) * t))

/** Variables CSS d'un thème. Une couleur trop claire est assombrie jusqu'à porter du texte blanc lisible (4,5:1). */
export function derive({ primary, bg = '#FFFFFF' }) {
  let p = primary.toUpperCase()
  let note = ''
  for (let i = 0; contrast(p, '#FFFFFF') < 4.5 && i < 40; i++) p = mix(p, '#000000', 0.06)
  if (p !== primary.toUpperCase()) note = 'Couleur assombrie pour rester lisible sous du texte blanc.'
  // un fond trop sombre rendrait le texte illisible : on l'éclaircit
  let b = bg.toUpperCase()
  for (let i = 0; contrast(b, '#23272F') < 7 && i < 40; i++) b = mix(b, '#FFFFFF', 0.1)
  return {
    note,
    vars: {
      '--sea-deep': p,
      '--sea': mix(p, '#FFFFFF', 0.15),
      '--accent-deep': p,
      '--tint': mix(p, '#FFFFFF', 0.9),
      '--tint-strong': mix(p, '#FFFFFF', 0.72),
      '--bg': mix(b, '#ECF0F4', 0.35),
    },
  }
}

const CACHE = 'rondo_theme'
const dark = () => window.matchMedia('(prefers-color-scheme: dark)').matches

/** Applique (ou retire) le thème ; mémorisé sur l'appareil pour éviter le changement de couleur au chargement. */
export function applyTheme(theme) {
  const root = document.documentElement
  const names = ['--sea-deep', '--sea', '--accent-deep', '--tint', '--tint-strong', '--bg']
  names.forEach((n) => root.style.removeProperty(n))
  try {
    if (theme) localStorage.setItem(CACHE, JSON.stringify(theme))
    else localStorage.removeItem(CACHE)
  } catch { /* stockage indisponible : le thème s'appliquera au prochain chargement */ }
  if (!theme?.primary || dark()) return
  for (const [k, v] of Object.entries(derive(theme).vars)) root.style.setProperty(k, v)
}

export function applyCachedTheme() {
  try {
    applyTheme(JSON.parse(localStorage.getItem(CACHE) || 'null'))
  } catch { /* rien en cache */ }
}
