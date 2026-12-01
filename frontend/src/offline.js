import { reactive } from 'vue'
import { api } from './api'
import { toast } from './toast'

// Badgeages faits sans réseau, renvoyés dès que la connexion revient avec l'heure de l'appareil.
// shortcut: file en mémoire seulement (le PIN ne doit jamais être écrit sur la tablette), donc perdue
// si la page est rechargée avant le retour du réseau ; passer à un jeton signé par le serveur si ça gêne.
export const queue = reactive([])

export function enqueue(body, label) {
  queue.push({ body: { ...body, clientTs: new Date().toISOString() }, label })
}

let flushing = false
export async function flush() {
  if (flushing || !queue.length || !navigator.onLine) return
  flushing = true
  try {
    while (queue.length) {
      const q = queue[0]
      try {
        await api('/pointage', { method: 'POST', body: q.body })
        queue.shift()
        toast(`${q.label} envoyé.`)
      } catch (e) {
        if (e.status === 0) break // toujours pas de réseau : on réessaiera
        queue.shift()
        toast(`${q.label} refusé : ${e.message}`, 'alert')
      }
    }
  } finally {
    flushing = false
  }
}

window.addEventListener('online', flush)
setInterval(flush, 30000)
