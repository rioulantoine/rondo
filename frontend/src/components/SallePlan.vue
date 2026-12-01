<script setup>
import { ref, computed, onMounted } from 'vue'
import { api } from '../api'
import { toast } from '../toast'

// Plan de salle : occupation d'un service, attribution des tables, et mode modification (glisser les tables).
const props = defineProps({ date: { type: String, required: true } })
const d = ref(null)
const zone = ref('salle')
const slot = ref('')
const picked = ref(null) // réservation en cours d'attribution
const editMode = ref(false)
const room = ref(null)
let drag = null

async function load() {
  d.value = await api(`/salle?date=${props.date}`)
  zone.value = d.value.zones[0]?.id || 'salle'
  if (!slot.value) slot.value = [...new Set(d.value.reservations.map((r) => r.slot))].sort()[0] || ''
}
onMounted(() => load().catch((e) => toast(e.message, 'alert')))

const mins = (hm) => +hm.slice(0, 2) * 60 + +hm.slice(3)
const tablesOf = (r) => r.tableIds || (r.tableId ? [r.tableId] : [])
const slots = computed(() => [...new Set((d.value?.reservations || []).map((r) => r.slot))].sort())
/** Réservations qui occupent la table au moment choisi (durée moyenne d'un repas). */
const active = computed(() => (d.value?.reservations || []).filter((r) => slot.value && Math.abs(mins(r.slot) - mins(slot.value)) < d.value.duration))
function occupant(t) {
  return active.value.find((r) => tablesOf(r).includes(t.id))
}
const unplaced = computed(() => active.value.filter((r) => !tablesOf(r).length))
const conflicts = computed(() => {
  const n = {}
  for (const r of active.value) for (const id of tablesOf(r)) n[id] = (n[id] || 0) + 1
  return n
})

async function assign(t) {
  if (editMode.value) return
  const occ = occupant(t)
  if (!picked.value) {
    if (occ) picked.value = occ
    return
  }
  const r = picked.value
  const ids = tablesOf(r).includes(t.id) ? tablesOf(r).filter((x) => x !== t.id) : [...tablesOf(r), t.id]
  try {
    await api(`/reservations/${r.id}/tables`, { method: 'PATCH', body: { tableIds: ids } })
    r.tableIds = ids
    toast(`${r.name} : table${ids.length > 1 ? 's' : ''} ${ids.map((id) => d.value.tables.find((x) => x.id === id)?.number).join(', ') || 'retirée'}.`)
  } catch (e) {
    toast(e.message, 'alert')
  }
}

function down(e, t) {
  if (!editMode.value) return
  e.target.setPointerCapture(e.pointerId)
  drag = { t, rect: room.value.getBoundingClientRect() }
}
function move(e) {
  if (!drag) return
  drag.t.x = Math.max(0, Math.min(92, ((e.clientX - drag.rect.left) / drag.rect.width) * 100 - 4))
  drag.t.y = Math.max(0, Math.min(90, ((e.clientY - drag.rect.top) / drag.rect.height) * 100 - 5))
}
const up = () => (drag = null)

async function saveLayout() {
  try {
    d.value.tables = (await api('/salle/tables', { method: 'PUT', body: { tables: d.value.tables } })).tables
    editMode.value = false
    toast('Plan enregistré.')
  } catch (e) {
    toast(e.message, 'alert')
  }
}
function addTable() {
  const n = d.value.tables.filter((t) => t.zone === zone.value).length + 1
  d.value.tables.push({ id: '', number: `${zone.value === 'terrasse' ? 'T' : 'S'}${n}`, zone: zone.value, seats: 2, shape: 'square', x: 45, y: 45 })
}
</script>

<template>
  <section v-if="d" class="stack">
    <div class="bar">
      <div class="seg" role="tablist">
        <button v-for="z in d.zones" :key="z.id" role="tab" :aria-selected="zone === z.id" class="seg-btn" :class="{ on: zone === z.id }" @click="zone = z.id">{{ z.name }}</button>
      </div>
      <label v-if="!editMode" class="field when"><span class="visually-hidden">Heure</span>
        <select v-model="slot" class="input"><option v-for="s in slots" :key="s" :value="s">Service de {{ s }}</option><option v-if="!slots.length" value="">Aucune réservation ce jour</option></select>
      </label>
      <span class="grow" />
      <template v-if="editMode">
        <button class="btn btn-secondary btn-sm" @click="addTable">Ajouter une table</button>
        <button class="btn btn-primary btn-sm" @click="saveLayout">Enregistrer le plan</button>
      </template>
      <button v-else class="btn btn-ghost btn-sm" @click="editMode = true; picked = null">Modifier le plan</button>
    </div>

    <p v-if="picked" class="state state-neutral pick">Touche une table pour {{ picked.name }}, {{ picked.party }} pers. <button class="link" @click="picked = null">Terminer</button></p>
    <p v-else-if="editMode" class="caption">Fais glisser les tables. Touche le numéro pour le changer.</p>

    <div ref="room" class="room panel" @pointermove="move" @pointerup="up" @pointercancel="up">
      <button v-for="t in d.tables.filter((x) => x.zone === zone)" :key="t.id || t.number" class="table" :class="[t.shape, occupant(t) && `st-${occupant(t).status}`, { conflict: conflicts[t.id] > 1, picked: picked && tablesOf(picked).includes(t.id), edit: editMode }]"
        :style="{ left: `calc(${t.x}% - ${t.x * 0.58}px)`, top: `calc(${t.y}% - ${t.y * 0.58}px)` }" :aria-label="`Table ${t.number}, ${t.seats} places${occupant(t) ? ', ' + occupant(t).name : ', libre'}`"
        @pointerdown="down($event, t)" @click="assign(t)">
        <input v-if="editMode" v-model="t.number" class="num-in" aria-label="Numéro de table" @pointerdown.stop />
        <span v-else class="num">{{ t.number }}</span>
        <span class="seats">{{ t.seats }}</span>
      </button>
    </div>

    <div v-if="!editMode && unplaced.length" class="panel pad">
      <h2>Sans table à {{ slot }}</h2>
      <ul class="register">
        <li v-for="r in unplaced" :key="r.id" class="row">
          <span class="grow"><strong>{{ r.name }}</strong> <span class="caption">{{ r.party }} pers., {{ r.slot }}</span></span>
          <button class="btn btn-secondary btn-sm" @click="picked = r">Placer</button>
        </li>
      </ul>
    </div>
    <p class="caption legend"><span class="sw free" /> Libre <span class="sw st-confirmee" /> Réservée <span class="sw st-arrivee" /> Arrivée <span class="sw conflict" /> Deux réservations sur la même table</p>
  </section>
  <div v-else class="skeleton" style="height: 320px" aria-busy="true" />
</template>

<style scoped>
.bar { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
.seg { display: flex; gap: 4px; padding: 4px; background: var(--sand-dark); border: 1px solid var(--line); border-radius: var(--r-m); }
.seg-btn { min-height: 40px; padding: 0 14px; border: none; border-radius: var(--r-s); background: none; color: var(--ink-soft); font-weight: 500; }
.seg-btn.on { background: var(--sand); color: var(--sea-deep); font-weight: 600; }
.when { width: 210px; }
.grow { flex: 1; }
.pick { justify-self: start; white-space: normal; }
.link { border: none; background: none; color: var(--sea-deep); font-weight: 600; text-decoration: underline; padding: 0 4px; }
.room { position: relative; height: 460px; overflow: hidden; background-color: var(--sand-dark); touch-action: none; }
.table { position: absolute; width: 58px; height: 58px; display: grid; place-items: center; align-content: center; gap: 0; border: 1.5px solid var(--line); background: var(--sand); color: var(--ink); border-radius: var(--r-m); font-weight: 650; }
.table.circle { border-radius: 50%; }
.table.edit { cursor: grab; border-style: dashed; }
.num { font-size: 14px; }
.seats { font-size: 11px; font-weight: 500; color: var(--ink-soft); }
.num-in { width: 3.2em; border: none; background: transparent; text-align: center; font: 650 13px var(--font-ui); color: var(--ink); }
.st-confirmee { background: var(--tint-strong); border-color: var(--accent-deep); }
.st-arrivee { background: var(--ok-bg); border-color: var(--ok); }
.st-noshow { background: var(--alert-bg); border-color: var(--alert); }
.table.conflict { box-shadow: 0 0 0 3px var(--alert); }
.table.picked { outline: 3px solid var(--sea-deep); outline-offset: 2px; }
.pad { padding: 4px 16px 8px; }
.pad h2 { padding-top: 14px; font-size: 16px; }
.row { display: flex; align-items: center; gap: 10px; padding: 10px 0; }
.legend { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 14px; }
.sw { display: inline-block; width: 14px; height: 14px; border-radius: 4px; border: 1.5px solid var(--line); vertical-align: -2px; margin-right: 4px; }
.sw.free { background: var(--sand); }
.sw.conflict { box-shadow: 0 0 0 2px var(--alert); background: var(--sand); }
@media (max-width: 560px) { .room { height: 380px; } }
</style>
