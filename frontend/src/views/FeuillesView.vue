<script setup>
import { ref, computed, onMounted } from 'vue'
import { ChevronLeft, ChevronRight, PenLine, Printer } from 'lucide-vue-next'
import { api } from '../api'
import { time, todayParis } from '../format'
import { toast } from '../toast'
import AppAvatar from '../components/AppAvatar.vue'
import SignaturePad from '../components/SignaturePad.vue'

const TYPES = { arrivee: 'Arrivée', depart: 'Départ', pause_debut: 'Début de pause', pause_fin: 'Fin de pause', jour_travaille: 'Journée travaillée' }
const d = ref(null)
const week = ref(todayParis())
const editing = ref(null) // { id, date, time }
const countersign = ref(null) // { name, signature }
const archives = ref(null)
const busy = ref(false)

async function load() {
  d.value = await api(`/feuilles?semaine=${week.value}`)
  week.value = d.value.week
}
onMounted(() => load().catch((e) => toast(e.message, 'alert')))

function shiftWeek(n) {
  const t = new Date(week.value + 'T12:00:00Z')
  t.setUTCDate(t.getUTCDate() + 7 * n)
  week.value = t.toISOString().slice(0, 10)
  load()
}
const h = (min) => `${Math.floor(min / 60)} h${min % 60 ? String(min % 60).padStart(2, '0') : ''}`
const dayLabel = (s) => new Date(s + 'T12:00:00').toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' })
const people = computed(() => (d.value?.people || []).filter((p) => p.days.length || p.signature.requestedAt))
function status(p) {
  const s = p.signature
  if (s.responsableSignedAt) return ['Signée par les deux', 'ok']
  if (s.signedAt) return ['Signée, à contresigner', 'warn']
  if (s.requestedAt) return ['Signature demandée', 'neutral']
  return null
}

async function saveTime() {
  try {
    await api(`/pointage/${editing.value.id}`, { method: 'PATCH', body: { date: editing.value.date, time: editing.value.time } })
    toast('Heure corrigée. L’heure d’origine reste visible.')
    editing.value = null
    await load()
  } catch (e) {
    toast(e.message, 'alert')
  }
}
async function request(p) {
  try {
    await api('/feuilles/demande', { method: 'POST', body: { semaine: week.value, name: p.name } })
    toast(`${p.name.split(' ')[0]} verra la feuille à signer à sa prochaine connexion.`)
    await load()
  } catch (e) {
    toast(e.message, 'alert')
  }
}
async function sendCountersign() {
  busy.value = true
  try {
    await api('/feuilles/contresignature', { method: 'POST', body: { semaine: week.value, ...countersign.value } })
    toast('Feuille contresignée et archivée.')
    countersign.value = null
    await load()
  } catch (e) {
    toast(e.message, 'alert')
  } finally {
    busy.value = false
  }
}
async function showArchives() {
  try {
    archives.value = (await api('/feuilles/archives')).archives
  } catch (e) {
    toast(e.message, 'alert')
  }
}
const print = () => window.print()
</script>

<template>
  <div class="stack">
    <div class="head">
      <h1>Feuilles d’heures</h1>
      <button class="btn btn-secondary btn-sm" @click="print"><Printer :size="18" :stroke-width="1.7" /> Imprimer</button>
    </div>
    <div class="week">
      <button class="btn btn-ghost icon" aria-label="Semaine précédente" @click="shiftWeek(-1)"><ChevronLeft :size="20" :stroke-width="1.7" /></button>
      <span class="wk">{{ d?.label }}</span>
      <button class="btn btn-ghost icon" aria-label="Semaine suivante" @click="shiftWeek(1)"><ChevronRight :size="20" :stroke-width="1.7" /></button>
    </div>

    <div v-if="!d" class="skeleton sk" aria-busy="true" />
    <template v-else>
      <p v-if="!people.length" class="muted">Aucun pointage cette semaine.</p>
      <article v-for="p in people" :key="p.id" class="panel person">
        <header class="p-head">
          <AppAvatar :name="p.name" :photo="p.photo" :size="44" />
          <div class="p-id">
            <span class="p-name">{{ p.name }}</span>
            <span class="caption"><span class="data">{{ h(p.totalMin) }}</span><template v-if="p.weeklyHours"> pour {{ p.weeklyHours }} h au contrat</template></span>
          </div>
          <span v-if="status(p)" class="state" :class="`state-${status(p)[1]}`">{{ status(p)[0] }}</span>
        </header>

        <ul class="register days">
          <li v-for="day in p.days" :key="day.date" class="day" :class="day.alerts.length && 'tone-warn'">
            <div class="d-head">
              <span class="d-name">{{ dayLabel(day.date) }}</span>
              <span class="data">{{ day.forfaitJour ? 'Journée' : h(day.workedMin) }}</span>
            </div>
            <div class="events">
              <template v-for="e in day.events" :key="e.id">
                <form v-if="editing?.id === e.id" class="edit" @submit.prevent="saveTime">
                  <input v-model="editing.time" type="time" class="input" :aria-label="`Nouvelle heure, ${TYPES[e.type]}`" />
                  <button class="btn btn-primary btn-sm">OK</button>
                  <button type="button" class="btn btn-ghost btn-sm" @click="editing = null">Annuler</button>
                </form>
                <button v-else class="ev" :title="e.originalTs ? `Corrigé par ${e.correctedBy}, heure d’origine ${time(e.originalTs)}` : 'Corriger l’heure'" @click="editing = { id: e.id, date: day.date, time: time(e.ts) }">
                  {{ TYPES[e.type] }} <span class="data">{{ time(e.ts) }}</span><span v-if="e.originalTs" class="tag">corrigé</span><span v-if="e.offline" class="tag">hors connexion</span>
                </button>
              </template>
            </div>
            <span v-for="a in day.alerts" :key="a" class="state state-warn">{{ a }}</span>
          </li>
        </ul>

        <footer class="p-foot">
          <div v-if="p.signature.dataUrl" class="sigs">
            <figure><img :src="p.signature.dataUrl" :alt="`Signature de ${p.name}`" /><figcaption class="caption">{{ p.name }}</figcaption></figure>
            <figure v-if="p.signature.responsableDataUrl"><img :src="p.signature.responsableDataUrl" alt="Signature du responsable" /><figcaption class="caption">{{ p.signature.responsableSignedBy }}</figcaption></figure>
          </div>
          <button v-if="!p.signature.requestedAt && p.days.length" class="btn btn-secondary btn-sm" @click="request(p)"><PenLine :size="18" :stroke-width="1.7" /> Demander la signature</button>
          <template v-if="p.signature.signedAt && !p.signature.responsableSignedAt">
            <div v-if="countersign?.name === p.name" class="cs">
              <SignaturePad @change="(s) => (countersign.signature = s)" />
              <div class="row-btns">
                <button class="btn btn-ghost btn-sm" @click="countersign = null">Annuler</button>
                <button class="btn btn-primary btn-sm" :disabled="busy || !countersign.signature" @click="sendCountersign">Contresigner</button>
              </div>
            </div>
            <button v-else class="btn btn-primary btn-sm" @click="countersign = { name: p.name, signature: null }">Contresigner</button>
          </template>
        </footer>
      </article>

      <section class="panel arch">
        <h2>Feuilles archivées</h2>
        <button v-if="!archives" class="btn btn-secondary btn-sm" @click="showArchives">Afficher les archives</button>
        <ul v-else-if="archives.length" class="register">
          <li v-for="a in archives" :key="a.id" class="a-row">
            <span class="grow"><span class="p-name">{{ a.employeeName }}</span><span class="caption">{{ a.periodLabel }}, <span class="data">{{ h(a.totalMinutes || 0) }}</span></span></span>
            <span class="state" :class="a.responsableSignedAt ? 'state-ok' : 'state-warn'">{{ a.responsableSignedAt ? 'Contresignée' : 'Signée' }}</span>
          </li>
        </ul>
        <p v-else class="muted">Aucune feuille signée pour l’instant.</p>
      </section>
    </template>
  </div>
</template>

<style scoped>
.head { display: flex; justify-content: space-between; align-items: center; gap: 12px; }
.week { display: flex; align-items: center; gap: 4px; }
.wk { flex: 1; text-align: center; font-weight: 600; }
.icon { width: 44px; padding: 0; }
.sk { height: 240px; }
.person { overflow: hidden; }
.p-head { display: flex; align-items: center; gap: 12px; padding: 14px 16px; border-bottom: 1px solid var(--line); flex-wrap: wrap; }
.p-id { flex: 1; display: grid; }
.p-name { font-weight: 650; }
.days > li { padding: 12px 16px; display: grid; gap: 8px; justify-items: start; }
.d-head { width: 100%; display: flex; justify-content: space-between; font-weight: 500; }
.d-name::first-letter { text-transform: uppercase; }
.events { display: flex; flex-wrap: wrap; gap: 6px; }
.ev { min-height: 36px; display: inline-flex; align-items: center; gap: 6px; padding: 0 10px; border: 1px solid var(--line); border-radius: 999px; background: var(--sand); color: var(--ink); font-size: 13px; }
@media (hover: hover) and (pointer: fine) { .ev:hover { border-color: var(--sea-deep); } }
.tag { font-size: 11px; color: var(--warn); font-weight: 600; }
.edit { display: flex; gap: 6px; align-items: center; }
.edit .input { width: 120px; min-height: 40px; padding: 6px 10px; }
.p-foot { display: grid; gap: 10px; justify-items: start; padding: 12px 16px 16px; border-top: 1px solid var(--line); }
.sigs { display: flex; gap: 16px; flex-wrap: wrap; }
.sigs figure { margin: 0; display: grid; gap: 2px; }
.sigs img { height: 52px; background: #FFFFFF; border: 1px solid var(--line); border-radius: var(--r-s); }
.cs { width: 100%; display: grid; gap: 8px; }
.row-btns { display: flex; gap: 8px; }
.arch { padding: 14px 16px; display: grid; gap: 10px; justify-items: start; }
.arch h2 { font-size: 16px; }
.arch .register { width: 100%; }
.a-row { display: flex; align-items: center; gap: 10px; padding: 10px 0; }
.grow { flex: 1; display: grid; }
@media print { .head button, .week button, .p-foot button, .arch button { display: none; } }
</style>
