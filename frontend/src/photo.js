// Fonds doux pour les avatars sans photo, chacun avec un texte foncé qui reste lisible (≥ 4,5:1).
export const AVATAR_TONES = [
  ['#DCEFEA', '#1F5F57'], // céladon
  ['#DCE8F5', '#24507A'], // glacier
  ['#E4F1E4', '#2A6236'], // menthe
  ['#F5E9D8', '#7A4A12'], // sable
  ['#F4E1E4', '#8A2F45'], // rose poudré
  ['#E7E3F3', '#4B3B8A'], // lavande
]

/** Même personne, même couleur, d'un appareil à l'autre. */
export function toneFor(name = '') {
  let h = 0
  for (const c of name) h = (h * 31 + c.codePointAt(0)) >>> 0
  return AVATAR_TONES[h % AVATAR_TONES.length]
}

/** Réduit une photo dans le navigateur : grande image et miniature carrée, en JPEG (format v1). */
export function resizePhoto(file) {
  return new Promise((resolve, reject) => {
    const url = URL.createObjectURL(file)
    const img = new Image()
    img.onload = () => {
      const draw = (size, square, quality) => {
        const s = Math.min(img.width, img.height)
        const scale = Math.min(1, size / (square ? s : Math.max(img.width, img.height)))
        const c = document.createElement('canvas')
        c.width = Math.round((square ? s : img.width) * scale)
        c.height = Math.round((square ? s : img.height) * scale)
        const sx = square ? (img.width - s) / 2 : 0
        const sy = square ? (img.height - s) / 2 : 0
        c.getContext('2d').drawImage(img, sx, sy, square ? s : img.width, square ? s : img.height, 0, 0, c.width, c.height)
        return c.toDataURL('image/jpeg', quality)
      }
      URL.revokeObjectURL(url)
      resolve({ full: draw(900, false, 0.75), thumb: draw(192, true, 0.7) })
    }
    img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('Photo illisible. Choisis une image JPEG ou PNG.')) }
    img.src = url
  })
}
