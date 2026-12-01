<script setup>
import { ref, reactive } from 'vue'
import { Plus, X } from 'lucide-vue-next'
import { api } from '../api'
import { toast } from '../toast'

const props = defineProps({ config: { type: Object, required: true } })
const emit = defineEmits(['saved'])
const c = reactive(JSON.parse(JSON.stringify({ loyalty: { enabled: false, visitsRequired: 10, reward: '' }, notifyEmail: '', ...props.config })))
const closeDate = ref('')
const busy = ref(false)

const addWindow = () => c.serviceWindows.push({ id: '', label: 'Service', start: '12:00', end: '14:00' })
function closeDay() {
  if (!closeDate.value) return
  c.closedSlots = { ...(c.closedSlots || {}), [closeDate.value]: allSlots() }
  closeDate.value = ''
}
function allSlots() {
  const out = []
  for (const w of c.serviceWindows) for (let m = +w.start.slice(0, 2) * 60 + +w.start.slice(3); m < +w.end.slice(0, 2) * 60 + +w.end.slice(3); m += 15) out.push(`${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`)
  return out
}
function reopen(date) {
  const x = { ...c.closedSlots }
  delete x[date]
  c.closedSlots = x
}
async function save() {
  busy.value = true
  try {
    emit('saved', (await api('/reservations/reglages', { method: 'PUT', body: c })).config)
    toast('Réglages enregistrés.')
  } catch (e) {
    toast(e.message, 'alert')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <form class="stack" @submit.prevent="save">
    <section class="panel pad stack">
      <h2>Établissement</h2>
      <div class="grid2">
        <label class="field"><span class="label">Nom affiché aux clients</span><input v-model="c.name" class="input" /></label>
        <label class="field"><span class="label">Personnes par table, au plus</span><input v-model.number="c.maxPartySize" type="number" min="1" max="60" class="input" /></label>
        <label class="field"><span class="label">Durée d’un repas (minutes)</span><input v-model.number="c.reservationDurationMin" type="number" min="30" max="300" step="15" class="input" /></label>
      </div>
    </section>

    <section class="panel pad stack">
      <h2>Services</h2>
      <div v-for="(w, i) in c.serviceWindows" :key="i" class="win">
        <input v-model="w.label" class="input" aria-label="Nom du service" />
        <input v-model="w.start" type="time" class="input" aria-label="Début" />
        <input v-model="w.end" type="time" class="input" aria-label="Fin" />
        <button type="button" class="btn btn-ghost icon" :aria-label="`Retirer ${w.label}`" :disabled="c.serviceWindows.length < 2" @click="c.serviceWindows.splice(i, 1)"><X :size="18" /></button>
      </div>
      <button type="button" class="btn btn-secondary btn-sm start" @click="addWindow"><Plus :size="18" /> Ajouter un service</button>
    </section>

    <section class="panel pad stack">
      <h2>Fermetures exceptionnelles</h2>
      <div class="row">
        <input v-model="closeDate" type="date" class="input" aria-label="Jour de fermeture" />
        <button type="button" class="btn btn-secondary" @click="closeDay">Fermer ce jour</button>
      </div>
      <ul class="closed">
        <li v-for="(slots, date) in c.closedSlots" :key="date"><span class="data">{{ date.split('-').reverse().join('/') }}</span> <span class="caption">{{ slots.length }} créneaux fermés</span> <button type="button" class="link" @click="reopen(date)">Rouvrir</button></li>
      </ul>
    </section>

    <section class="panel pad stack">
      <h2>Fidélité</h2>
      <label class="check"><input v-model="c.loyalty.enabled" type="checkbox" /> Récompenser les clients fidèles</label>
      <div v-if="c.loyalty.enabled" class="grid2">
        <label class="field"><span class="label">Après combien de réservations</span><input v-model.number="c.loyalty.visitsRequired" type="number" min="1" max="50" class="input" /></label>
        <label class="field"><span class="label">Récompense</span><input v-model="c.loyalty.reward" class="input" placeholder="Un dessert offert" /></label>
      </div>
    </section>

    <section class="panel pad stack">
      <h2>E-mails</h2>
      <p class="caption">Confirmation au client avec son lien d’annulation, et copie au restaurant, envoyées par EmailJS. Dans le compte EmailJS, active l’option qui autorise l’API pour les applications hors navigateur.</p>
      <div class="grid2">
        <label class="field"><span class="label">Service ID</span><input v-model="c.emailjsServiceId" class="input" autocomplete="off" /></label>
        <label class="field"><span class="label">Clé publique</span><input v-model="c.emailjsPublicKey" class="input" autocomplete="off" /></label>
        <label class="field"><span class="label">Modèle de confirmation (client)</span><input v-model="c.emailjsTemplateId" class="input" autocomplete="off" /></label>
        <label class="field"><span class="label">Modèle de notification (restaurant)</span><input v-model="c.emailjsNotifyTemplateId" class="input" autocomplete="off" /></label>
        <label class="field"><span class="label">E-mail du restaurant</span><input v-model="c.notifyEmail" type="email" class="input" /></label>
      </div>
    </section>

    <button class="btn btn-primary" :disabled="busy">Enregistrer les réglages</button>
  </form>
</template>

<style scoped>
.pad { padding: 16px; }
.pad h2 { font-size: 16px; }
.grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.win { display: grid; grid-template-columns: 1fr 120px 120px 44px; gap: 8px; }
.icon { width: 44px; padding: 0; }
.start { justify-self: start; }
.row { display: flex; gap: 10px; flex-wrap: wrap; }
.row .input { width: 200px; }
.closed { list-style: none; margin: 0; padding: 0; display: grid; gap: 6px; }
.link { border: none; background: none; color: var(--sea-deep); font-weight: 600; min-height: 32px; }
@media (max-width: 560px) { .grid2 { grid-template-columns: 1fr; } .win { grid-template-columns: 1fr 1fr 44px; } .win > :first-child { grid-column: 1 / -1; } }
</style>
