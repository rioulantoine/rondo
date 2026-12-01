<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { Plus, Paperclip } from 'lucide-vue-next'
import { api } from '../api'
import { day, todayParis } from '../format'
import { toast } from '../toast'
import SignaturePad from '../components/SignaturePad.vue'

const TABS = [
  { id: 'incidents', label: 'Incidents', manage: 'incidents' },
  { id: 'absences', label: 'Absences', manage: 'absences' },
  { id: 'non-justifiees', label: 'Non justifiées', manage: 'absences' },
]
const d = ref(null)
const tab = ref('incidents')
const form = ref(null)
const busy = ref(false)

async function load() {
  d.value = await api('/rh')
  if (!d.value.manage.incidents && !d.value.manage.absences) api('/rh/vu', { method: 'POST' }).catch(() => {})
}
onMounted(() => load().catch((e) => toast(e.message, 'alert')))

const manage = computed(() => d.value?.manage[TABS.find((t) => t.id === tab.value).manage])
const anyManage = computed(() => d.value && (d.value.manage.incidents || d.value.manage.absences))
const list = computed(() => [...(d.value?.[tab.value] || [])].sort((a, b) => (b.date || b.startDate).localeCompare(a.date || a.startDate)))
const period = (r) => (r.date ? (r.endDate && r.endDate !== r.date ? `Du ${day(r.date)} au ${day(r.endDate)}` : `Le ${day(r.date)}${r.time ? ' à ' + r.time : ''}`) : r.startDate === r.endDate ? `Le ${day(r.startDate)}` : `Du ${day(r.startDate)} au ${day(r.endDate)}`)
const kind = (r) => (tab.value === 'incidents' ? (r.endDate && r.endDate !== r.date ? 'Mise à pied' : 'Renvoi pour la journée') : r.category)

function start() {
  const t = todayParis()
  form.value = reactive({ employeeName: d.value.team[0] || '', date: t, time: '', endDate: '', reasonCategory: d.value.reasons[0], startDate: t, category: d.value.categories[0], details: '', responsableSignature: null, employeeSignature: null, justificatif: null })
}

function pickFile(e) {
  const file = e.target.files?.[0]
  if (!file) return
  if (file.size > 650000) { toast('Fichier trop lourd : 650 Ko au plus.', 'alert'); return }
  const r = new FileReader()
  r.onload = () => (form.value.justificatif = { dataUrl: r.result, fileName: file.name })
  r.readAsDataURL(file)
}

async function save() {
  busy.value = true
  try {
    const f = { ...form.value }
    if (tab.value !== 'incidents') f.endDate = f.endDate || f.startDate
    await api(`/rh/${tab.value}`, { method: 'POST', body: f })
    toast('Fiche enregistrée et signée.')
    form.value = null
    await load()
  } catch (e) {
    toast(e.message, 'alert')
  } finally {
    busy.value = false
  }
}

async function openJustificatif(r) {
  try {
    const j = await api(`/rh/justificatif/${r.id}`)
    const a = document.createElement('a')
    a.href = j.dataUrl
    a.download = j.fileName || 'justificatif'
    a.click()
  } catch (e) {
    toast(e.message, 'alert')
  }
}
</script>

<template>
  <div class="stack">
    <h1>{{ anyManage ? 'Ressources humaines' : 'Mes fiches' }}</h1>
    <div class="tabs" role="tablist">
      <button v-for="t in TABS" :key="t.id" role="tab" class="tab" :class="{ on: tab === t.id }" :aria-selected="tab === t.id" @click="tab = t.id; form = null">{{ t.label }}</button>
    </div>

    <div v-if="!d" class="skeleton sk" aria-busy="true" />
    <template v-else>
      <button v-if="manage && !form" class="btn btn-primary start" @click="start"><Plus :size="20" :stroke-width="1.7" /> {{ tab === 'incidents' ? 'Signaler un incident' : 'Enregistrer une absence' }}</button>

      <form v-if="form" class="panel pad stack" @submit.prevent="save">
        <label class="field"><span class="label">Employé</span>
          <select v-model="form.employeeName" class="input"><option v-for="n in d.team" :key="n">{{ n }}</option></select>
        </label>
        <div class="grid2">
          <template v-if="tab === 'incidents'">
            <label class="field"><span class="label">Date</span><input v-model="form.date" type="date" class="input" /></label>
            <label class="field"><span class="label">Heure</span><input v-model="form.time" type="time" class="input" /></label>
            <label class="field"><span class="label">Motif</span><select v-model="form.reasonCategory" class="input"><option v-for="r in d.reasons" :key="r">{{ r }}</option></select></label>
            <label class="field"><span class="label">Jusqu’au (mise à pied)</span><input v-model="form.endDate" type="date" class="input" /></label>
          </template>
          <template v-else>
            <label class="field"><span class="label">Du</span><input v-model="form.startDate" type="date" class="input" /></label>
            <label class="field"><span class="label">Au</span><input v-model="form.endDate" type="date" class="input" /></label>
            <label v-if="tab === 'absences'" class="field"><span class="label">Motif</span><select v-model="form.category" class="input"><option v-for="c in d.categories" :key="c">{{ c }}</option></select></label>
          </template>
        </div>
        <label class="field"><span class="label">{{ tab === 'absences' ? 'Précision' : tab === 'incidents' ? 'Ce qui s’est passé' : 'Circonstances' }}</span>
          <textarea v-model="form.details" class="input" rows="3" maxlength="1000" />
        </label>
        <label v-if="tab === 'absences'" class="btn btn-secondary btn-sm file">
          <Paperclip :size="18" :stroke-width="1.7" /> {{ form.justificatif ? form.justificatif.fileName : 'Joindre un justificatif (photo ou PDF)' }}
          <input type="file" accept="image/*,application/pdf" class="visually-hidden" @change="pickFile" />
        </label>
        <div class="field"><span class="label">Signature du responsable</span><SignaturePad @change="(s) => (form.responsableSignature = s)" /></div>
        <div v-if="tab === 'incidents'" class="field"><span class="label">Signature de {{ form.employeeName }}</span><SignaturePad @change="(s) => (form.employeeSignature = s)" /></div>
        <div class="row-btns">
          <button type="button" class="btn btn-secondary" @click="form = null">Annuler</button>
          <button class="btn btn-primary grow" :disabled="busy || !form.responsableSignature || (tab === 'incidents' && !form.employeeSignature)">Enregistrer</button>
        </div>
      </form>

      <ul v-if="list.length" class="register panel list">
        <li v-for="r in list" :key="r.id" class="rec" :class="tab === 'absences' ? 'tone-ok' : 'tone-alert'">
          <div class="rec-head">
            <span class="name">{{ r.employeeName }}</span>
            <span class="state" :class="tab === 'absences' ? 'state-ok' : 'state-alert'">{{ kind(r) }}</span>
          </div>
          <span class="caption">{{ period(r) }}{{ r.reasonCategory ? ', ' + r.reasonCategory.toLowerCase() : '' }}</span>
          <p v-if="r.details" class="details">{{ r.details }}</p>
          <div class="sigs">
            <figure v-if="r.responsableSignature"><img :src="r.responsableSignature" alt="Signature du responsable" /><figcaption class="caption">{{ r.createdBy }}</figcaption></figure>
            <figure v-if="r.employeeSignature"><img :src="r.employeeSignature" :alt="`Signature de ${r.employeeName}`" /><figcaption class="caption">{{ r.employeeName }}</figcaption></figure>
          </div>
          <button v-if="r.hasJustificatif" class="btn btn-ghost btn-sm just" @click="openJustificatif(r)"><Paperclip :size="16" :stroke-width="1.7" /> Justificatif</button>
        </li>
      </ul>
      <p v-else class="muted">{{ anyManage ? 'Rien d’enregistré dans ce registre.' : 'Aucune fiche à ton nom.' }}</p>
    </template>
  </div>
</template>

<style scoped>
.sk { height: 200px; }
.tabs { display: flex; gap: 4px; padding: 4px; background: var(--sand-dark); border: 1px solid var(--line); border-radius: var(--r-m); overflow-x: auto; scrollbar-width: none; }
.tab { flex: 1 0 auto; min-height: 44px; padding: 0 12px; border: none; border-radius: var(--r-s); background: transparent; color: var(--ink-soft); font-weight: 500; font-size: 15px; }
.tab.on { background: var(--sand); color: var(--sea-deep); font-weight: 600; box-shadow: 0 1px 2px rgb(28 42 74 / .08); }
.start { justify-self: start; }
.pad { padding: 16px; }
.grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.file { justify-self: start; }
.row-btns { display: flex; gap: 10px; }
.grow { flex: 1; }
.list { overflow: hidden; }
.rec { display: grid; gap: 6px; padding: 14px 16px !important; }
.rec-head { display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; }
.name { font-weight: 650; }
.details { font-size: 15px; }
.sigs { display: flex; gap: 16px; flex-wrap: wrap; }
.sigs figure { margin: 0; display: grid; gap: 2px; }
.sigs img { height: 48px; background: #FFFFFF; border: 1px solid var(--line); border-radius: var(--r-s); }
.just { justify-self: start; padding: 0 6px; }
@media (max-width: 520px) { .grid2 { grid-template-columns: 1fr; } }
</style>
