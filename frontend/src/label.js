// Étiquette produit ouvert 60 × 40 mm (ratio 3:2), dessinée comme dans la charte : espace et numéro,
// produit, ouverture, date limite en gros, lot, visa. Retourne une image PNG.
const TZ = 'Europe/Paris'
const d = (iso) => new Date(iso).toLocaleString('fr-FR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit', timeZone: TZ })
const ymd = (s) => (s ? `${s.slice(8, 10)}/${s.slice(5, 7)}` : '')

export function labelImage(entry, { space, number }) {
  const W = 720, H = 480
  const c = document.createElement('canvas')
  c.width = W
  c.height = H
  const x = c.getContext('2d')
  const font = (w, s) => `${w} ${s}px "Schibsted Grotesk", Arial, sans-serif`
  const mono = (w, s) => `${w} ${s}px "IBM Plex Mono", Menlo, monospace`
  x.fillStyle = '#FFFFFF'
  x.fillRect(0, 0, W, H)
  x.strokeStyle = '#1C2A4A'
  x.lineWidth = 4
  x.strokeRect(2, 2, W - 4, H - 4)

  x.fillStyle = '#5A606B'
  x.font = mono(500, 22)
  x.fillText(`${space.toUpperCase()} · N° ${String(number).padStart(4, '0')}`, 32, 52)

  x.fillStyle = '#1C2A4A'
  x.font = font(700, 40)
  const words = (entry.product || '').split(' ')
  let line = '', y = 108
  for (const w of words) {
    if (x.measureText(line + w).width > W - 64 && line) { x.fillText(line.trim(), 32, y); y += 46; line = '' }
    line += w + ' '
  }
  x.fillText(line.trim(), 32, y)

  y = Math.max(y + 56, 220)
  x.fillStyle = '#5A606B'
  x.font = font(500, 20)
  x.fillText('Ouvert le', 32, y)
  if (entry.date) x.fillText('À jeter le', 380, y)
  x.fillStyle = '#23272F'
  x.font = mono(500, 30)
  x.fillText(d(entry.ts), 32, y + 40)
  if (entry.date) {
    x.fillStyle = '#B42318'
    x.font = mono(600, 52)
    x.fillText(ymd(entry.date), 380, y + 48)
  }

  x.fillStyle = '#23272F'
  x.font = mono(500, 22)
  if (entry.lot) x.fillText(`LOT ${entry.lot}`, 32, H - 36)
  x.font = font(600, 22)
  const visa = `Visa ${(entry.staff || '').trim().slice(0, 2).toUpperCase()}`
  x.fillText(visa, W - 32 - x.measureText(visa).width, H - 36)
  return c.toDataURL('image/png')
}
