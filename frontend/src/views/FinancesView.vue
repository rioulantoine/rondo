<script setup>
import { ref, reactive, computed, onMounted, watch } from 'vue'
import { FileDown } from 'lucide-vue-next'
import { api, session } from '../api'
import { day, todayParis } from '../format'
import { toast } from '../toast'
import TrendBars from '../components/TrendBars.vue'

const owner = computed(() => session.person.owner)
const TABS = [{ id: 'pourboires', label: 'Pourboires' }, { id: 'export', label: 'Export comptable' }, { id: 'tendances', label: 'Tendances' }]
const tab = ref('pourboires')
const h = (min) => `${Math.floor(min / 60)} h${min % 60 ? String(min % 60).padStart(2, '0') : ''}`
const eur = (n) => n.toLocaleString('fr-FR', { style: 'currency', currency: 'EUR' })
const monthName = (m) => new Date(m + '-15T12:00:00').toLocaleDateString('fr-FR', { month: 'short' })

// ---------- pourboires ----------
const history = ref(null)
const weekAgo = new Date(Date.now() - 6 * 86400000).toLocaleDateString('sv-SE', { timeZone: 'Europe/Paris' })
const tip = reactive({ startDate: weekAgo, endDate: todayParis(), totalAmount: '', names: [] })
const preview = ref(null)
const busy = ref(false)
async function loadHistory() {
  history.value = (await api('/pourboires')).distributions
}
async function compute() {
  busy.value = true
  try {
    preview.value = await api('/pourboires/calcul', { method: 'POST', body: { ...tip, totalAmount: Number(String(tip.totalAmount).replace(',', '.')) } })
    // premier calcul : salle et bar proposés par défaut (règle v1), la sélection relance le calcul
    if (!tip.names.length) tip.names = [...preview.value.suggested]
  } catch (e) {
    toast(e.message, 'alert')
  } finally {
    busy.value = false
  }
}
async function saveTip() {
  try {
    await api('/pourboires', { method: 'POST', body: { ...tip, totalAmount: Number(String(tip.totalAmount).replace(',', '.')) } })
    toast('Répartition enregistrée. Chacun la voit dans ses pourboires.')
    preview.value = null
    await loadHistory()
  } catch (e) {
    toast(e.message, 'alert')
  }
}
watch(() => [...tip.names], () => preview.value && compute())

// ---------- export comptable ----------
const month = ref(new Date(Date.now() - 20 * 86400000).toISOString().slice(0, 7))
const exp = ref(null)
async function loadExport() {
  exp.value = await api(`/export-comptable?mois=${month.value}`)
}
function csv() {
  const rows = [['Salarié', 'Contrat', 'Heures contrat', 'Heures pointées', 'Incidents', 'Absences justifiées (jours)', 'Absences non justifiées (jours)']]
  for (const r of exp.value.rows) rows.push([r.name, r.contract, r.weeklyHours ?? '', (r.workedMin / 60).toFixed(2).replace('.', ','), r.incidents.map((i) => `${day(i.date)} ${i.reason}`).join(' / '), r.justifiedDays, r.unjustifiedDays])
  const text = '﻿' + rows.map((r) => r.map((c) => `"${String(c).replaceAll('"', '""')}"`).join(';')).join('\r\n')
  const a = document.createElement('a')
  a.href = URL.createObjectURL(new Blob([text], { type: 'text/csv;charset=utf-8' }))
  a.download = `export-comptable-${exp.value.month}.csv`
  a.click()
}

// ---------- tendances ----------
const tr = ref(null)
async function loadTrends() {
  tr.value = await api('/tendances')
}

async function open(id) {
  try {
    if (id === 'pourboires' && !history.value) await loadHistory()
    if (id === 'export' && !exp.value) await loadExport()
    if (id === 'tendances' && !tr.value) await loadTrends()
  } catch (e) {
    toast(e.message, 'alert')
  }
}
watch(tab, open)
onMounted(() => open(tab.value))
</script>

<template>
  <div class="stack">
    <h1>{{ owner ? 'Finances' : 'Mes pourboires' }}</h1>
    <div v-if="owner" class="tabs" role="tablist">
      <button v-for="t in TABS" :key="t.id" role="tab" class="tab" :class="{ on: tab === t.id }" :aria-selected="tab === t.id" @click="tab = t.id">{{ t.label }}</button>
    </div>

    <!-- pourboires -->
    <template v-if="tab === 'pourboires'">
      <form v-if="owner" class="panel pad stack" @submit.prevent="compute">
        <h2>Nouvelle répartition</h2>
        <div class="grid3">
          <label class="field"><span class="label">Du</span><input v-model="tip.startDate" type="date" class="input" /></label>
          <label class="field"><span class="label">Au</span><input v-model="tip.endDate" type="date" class="input" /></label>
          <label class="field"><span class="label">Montant collecté (€)</span><input v-model="tip.totalAmount" class="input data" inputmode="decimal" placeholder="0,00" /></label>
        </div>
        <fieldset v-if="preview" class="who">
          <legend class="label">Qui partage le tronc</legend>
          <label v-for="(min, name) in preview.minutes" :key="name" class="check"><input v-model="tip.names" type="checkbox" :value="name" /> {{ name }} <span class="caption data">{{ h(min) }}</span></label>
        </fieldset>
        <button class="btn btn-secondary" :disabled="busy || !tip.totalAmount">Calculer la répartition</button>
        <template v-if="preview?.distribution.length">
          <table class="tbl">
            <thead><tr><th>Salarié</th><th>Heures</th><th>Part</th><th>Montant</th></tr></thead>
            <tbody>
              <tr v-for="r in preview.distribution" :key="r.employeeName"><th scope="row">{{ r.employeeName }}</th><td class="data">{{ h(r.minutes) }}</td><td class="data">{{ (r.share * 100).toFixed(1).replace('.', ',') }} %</td><td class="data">{{ eur(r.amount) }}</td></tr>
            </tbody>
          </table>
          <button type="button" class="btn btn-primary" @click="saveTip">Enregistrer la répartition</button>
        </template>
        <p v-else-if="preview" class="muted">Personne de sélectionné n’a pointé sur cette période.</p>
      </form>

      <div v-if="history" class="panel list">
        <h2>{{ owner ? 'Répartitions enregistrées' : 'Mes parts' }}</h2>
        <ul v-if="history.length" class="register">
          <li v-for="d in history" :key="d.id" class="row">
            <span class="grow"><span class="name">Du {{ day(d.startDate) }} au {{ day(d.endDate) }}</span>
              <span class="caption">{{ owner ? d.distribution.map((x) => `${x.employeeName.split(' ')[0]} ${eur(x.amount)}`).join(', ') : `${h(d.mine.minutes)} pointées, ${(d.mine.share * 100).toFixed(1).replace('.', ',')} % du tronc` }}</span></span>
            <span class="amount">{{ eur(owner ? d.totalAmount : d.mine.amount) }}</span>
          </li>
        </ul>
        <p v-else class="muted empty">Aucune répartition pour l’instant.</p>
      </div>
    </template>

    <!-- export comptable -->
    <template v-if="tab === 'export'">
      <div class="tools">
        <label class="field m"><span class="label">Mois</span><input v-model="month" type="month" class="input" @change="loadExport" /></label>
        <button v-if="exp" class="btn btn-primary" @click="csv"><FileDown :size="20" :stroke-width="1.7" /> Télécharger le fichier (Excel)</button>
      </div>
      <div v-if="exp" class="panel scroll">
        <table class="tbl wide">
          <thead><tr><th>Salarié</th><th>Contrat</th><th>Heures pointées</th><th>Incidents</th><th>Absences justifiées</th><th>Non justifiées</th></tr></thead>
          <tbody>
            <tr v-for="r in exp.rows" :key="r.name">
              <th scope="row">{{ r.name }}</th>
              <td>{{ [r.contract, r.weeklyHours && r.weeklyHours + ' h'].filter(Boolean).join(', ') }}</td>
              <td class="data">{{ h(r.workedMin) }}</td>
              <td>{{ r.incidents.map((i) => `${day(i.date)}, ${i.reason.toLowerCase()}`).join(' ; ') }}</td>
              <td class="data">{{ r.justifiedDays ? r.justifiedDays + ' j' : '' }}</td>
              <td class="data">{{ r.unjustifiedDays ? r.unjustifiedDays + ' j' : '' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <!-- tendances -->
    <div v-if="tab === 'tendances' && tr" class="trends">
      <TrendBars class="panel" title="Relevés de température conformes" :max="100"
        :points="tr.temps.map((t) => ({ label: monthName(t.month), value: t.count ? (100 * t.ok) / t.count : 0, display: t.count ? `${Math.round((100 * t.ok) / t.count)} %` : 'aucun relevé' }))" />
      <TrendBars class="panel" title="Tâches d’hygiène faites, 14 derniers jours" :max="100"
        :points="tr.tasks.map((t) => ({ label: day(t.date), value: t.total ? (100 * t.done) / t.total : 0, display: `${t.done} sur ${t.total}` }))" />
      <TrendBars class="panel" title="Jours d’absence par mois"
        :points="tr.absence.map((a) => ({ label: monthName(a.month), value: a.days, display: `${a.days} j` }))" />
    </div>
  </div>
</template>

<style scoped>
.tabs { display: flex; gap: 4px; padding: 4px; background: var(--sand-dark); border: 1px solid var(--line); border-radius: var(--r-m); overflow-x: auto; scrollbar-width: none; }
.tab { flex: 1 0 auto; min-height: 44px; padding: 0 12px; border: none; border-radius: var(--r-s); background: transparent; color: var(--ink-soft); font-weight: 500; font-size: 15px; }
.tab.on { background: var(--sand); color: var(--sea-deep); font-weight: 600; box-shadow: 0 1px 2px rgb(28 42 74 / .08); }
.pad { padding: 16px; }
.pad h2, .list h2 { font-size: 16px; }
.grid3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; }
.who { border: none; margin: 0; padding: 0; display: grid; gap: 8px; }
.who legend { margin-bottom: 8px; }
.tbl { width: 100%; border-collapse: collapse; font-size: 14px; }
.tbl th, .tbl td { padding: 8px 10px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
.tbl thead th { font-weight: 600; color: var(--ink-soft); font-size: 13px; }
.tbl tbody th { font-weight: 600; }
.tbl td.data { text-align: right; white-space: nowrap; }
.wide { min-width: 720px; }
.scroll { overflow-x: auto; }
.list { padding: 14px 16px 4px; }
.row { display: flex; align-items: center; gap: 12px; padding: 12px 0; }
.grow { flex: 1; display: grid; gap: 2px; }
.name { font-weight: 600; }
.amount { font-weight: 650; }
.empty { padding: 8px 0 12px; }
.tools { display: flex; align-items: flex-end; gap: 12px; flex-wrap: wrap; }
.m { width: 200px; }
.trends { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 14px; }
@media (max-width: 560px) { .grid3 { grid-template-columns: 1fr; } }
</style>
