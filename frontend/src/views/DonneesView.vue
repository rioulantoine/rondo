<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { Check, Download, DatabaseBackup } from 'lucide-vue-next'
import { api, session } from '../api'
import { PRESETS, derive, applyTheme } from '../theme'
import { toast } from '../toast'

const d = ref(null)
const busy = ref(false)
const theme = reactive({ primary: session.restaurant?.theme?.primary || '#1C2A4A', bg: session.restaurant?.theme?.bg || '#FFFFFF', preset: session.restaurant?.theme?.preset || null })
const preview = computed(() => derive(theme))
const stampLabel = (s) => {
  const [y, m, dd, extra] = s.split('-')
  return `${dd}/${m}/${y}${extra ? ' (avant restauration)' : ''}`
}

async function load() {
  d.value = await api('/donnees')
}
onMounted(() => load().catch((e) => toast(e.message, 'alert')))

function pick(p) {
  Object.assign(theme, { primary: p.primary, bg: p.bg, preset: p.id })
  applyTheme(theme)
}
async function saveTheme(reset = false) {
  try {
    const r = await api('/reglages/couleurs', { method: 'PUT', body: reset ? { reset: true } : theme })
    session.restaurant.theme = r.theme
    applyTheme(r.theme)
    if (reset) Object.assign(theme, { primary: '#1C2A4A', bg: '#FFFFFF', preset: null })
    toast(reset ? 'Couleurs d’origine rétablies.' : 'Couleurs enregistrées pour tout le restaurant.')
  } catch (e) {
    toast(e.message, 'alert')
  }
}

async function run(fn, message) {
  busy.value = true
  try {
    const r = await fn()
    if (message) toast(typeof message === 'function' ? message(r) : message)
    await load()
  } catch (e) {
    toast(e.message, 'alert')
  } finally {
    busy.value = false
  }
}
const backupNow = () => run(() => api('/donnees/sauvegarde', { method: 'POST' }), (r) => `Sauvegarde faite : ${r.count} documents.`)
const restore = (s) => confirm(`Remettre toutes les données dans leur état du ${stampLabel(s)} ? L’état actuel est sauvegardé juste avant.`) && run(() => api('/donnees/restauration', { method: 'POST', body: { stamp: s } }), (r) => `${r.restored} documents restaurés.`)
const remove = (s) => confirm(`Supprimer la sauvegarde du ${stampLabel(s)} ?`) && run(() => api(`/donnees/sauvegarde/${s}`, { method: 'DELETE' }), 'Sauvegarde supprimée.')
const setRetention = (e) => run(() => api('/donnees/conservation', { method: 'PUT', body: { years: e.target.value ? Number(e.target.value) : null } }), 'Durée de conservation enregistrée.')
const purge = () => confirm(`Supprimer définitivement ${d.value.expiredCount} registres d’hygiène anciens ? Pense à faire un export avant.`) && run(() => api('/donnees/purge', { method: 'POST' }), (r) => `${r.deleted} registres supprimés.`)

async function exportAll() {
  try {
    const data = await api('/donnees/export')
    const a = document.createElement('a')
    a.href = URL.createObjectURL(new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' }))
    a.download = `rondo-${data.etablissement}-${data.exporteLe.slice(0, 10)}.json`
    a.click()
  } catch (e) {
    toast(e.message, 'alert')
  }
}
</script>

<template>
  <div class="stack">
    <h1>Données et couleurs</h1>

    <section class="panel pad stack">
      <h2>Couleurs du restaurant</h2>
      <p class="caption">Elles s’appliquent à toute l’équipe et à la page de réservation des clients. Les couleurs d’alerte restent fixes.</p>
      <ul class="presets">
        <li v-for="p in PRESETS" :key="p.id">
          <button class="preset" :class="{ on: theme.preset === p.id }" :aria-pressed="theme.preset === p.id" @click="pick(p)">
            <span class="sw" :style="{ background: p.bg }"><span :style="{ background: p.primary }" /></span>
            {{ p.name }}
          </button>
        </li>
      </ul>
      <div class="custom">
        <label class="field"><span class="label">Couleur principale</span><input v-model="theme.primary" type="color" class="color" @input="theme.preset = null; applyTheme(theme)" /></label>
        <label class="field"><span class="label">Fond</span><input v-model="theme.bg" type="color" class="color" @input="theme.preset = null; applyTheme(theme)" /></label>
        <div class="demo" :style="{ background: preview.vars['--bg'] }">
          <span class="demo-btn" :style="{ background: preview.vars['--sea-deep'] }">Enregistrer le relevé</span>
          <span class="demo-tag" :style="{ background: preview.vars['--tint'], color: preview.vars['--sea-deep'] }">Sélection</span>
        </div>
      </div>
      <p v-if="preview.note" class="state state-warn">{{ preview.note }}</p>
      <div class="row-btns">
        <button class="btn btn-ghost" @click="saveTheme(true)">Couleurs d’origine</button>
        <button class="btn btn-primary" @click="saveTheme()">Enregistrer pour tout le restaurant</button>
      </div>
    </section>

    <div v-if="!d" class="skeleton" style="height: 200px" aria-busy="true" />
    <template v-else>
      <section class="panel pad stack">
        <h2>Sauvegardes</h2>
        <p class="caption">Une sauvegarde est faite chaque jour au premier passage du responsable. Les 10 dernières sont gardées.</p>
        <ul v-if="d.backups.length" class="register">
          <li v-for="s in d.backups" :key="s" class="row">
            <DatabaseBackup :size="20" :stroke-width="1.7" class="ico" />
            <span class="grow">{{ stampLabel(s) }}</span>
            <button class="btn btn-ghost btn-sm" :disabled="busy" @click="restore(s)">Restaurer</button>
            <button class="btn btn-ghost btn-sm del" :disabled="busy" @click="remove(s)">Supprimer</button>
          </li>
        </ul>
        <p v-else class="muted">Aucune sauvegarde pour l’instant.</p>
        <div class="row-btns">
          <button class="btn btn-secondary" :disabled="busy" @click="backupNow">{{ busy ? 'Un instant…' : 'Sauvegarder maintenant' }}</button>
          <button class="btn btn-secondary" @click="exportAll"><Download :size="18" :stroke-width="1.7" /> Exporter toutes les données</button>
        </div>
      </section>

      <section class="panel pad stack">
        <h2>Conservation des registres d’hygiène</h2>
        <p class="caption">Ne touche jamais au pointage, au planning, à la paie ni aux réservations.</p>
        <label class="field ret"><span class="label">Garder les registres</span>
          <select class="input" :value="d.retentionYears || ''" @change="setRetention">
            <option value="">Sans limite</option><option value="1">1 an</option><option value="2">2 ans</option><option value="3">3 ans</option><option value="5">5 ans</option>
          </select>
        </label>
        <p v-if="d.retentionYears" class="caption"><Check :size="14" /> {{ d.expiredCount }} registre{{ d.expiredCount > 1 ? 's' : '' }} plus ancien{{ d.expiredCount > 1 ? 's' : '' }} que {{ d.retentionYears }} an{{ d.retentionYears > 1 ? 's' : '' }}.</p>
        <button v-if="d.expiredCount" class="btn btn-danger start" :disabled="busy" @click="purge">Supprimer les registres trop anciens</button>
      </section>
    </template>
  </div>
</template>

<style scoped>
.pad { padding: 16px; }
.pad h2 { font-size: 16px; }
.presets { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 8px; }
.preset { width: 100%; min-height: 48px; display: flex; align-items: center; gap: 10px; padding: 6px 10px; border: 1px solid var(--line); border-radius: var(--r-m); background: var(--sand); color: var(--ink); font-size: 14px; text-align: left; }
.preset.on { border-color: var(--sea-deep); box-shadow: 0 0 0 2px var(--tint-strong); }
.sw { width: 30px; height: 30px; border-radius: 8px; border: 1px solid var(--line); display: grid; place-items: center; flex: none; }
.sw span { width: 16px; height: 16px; border-radius: 50%; }
.custom { display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end; }
.color { width: 64px; height: 44px; padding: 2px; border: 1px solid var(--line); border-radius: var(--r-m); background: var(--sand); }
.demo { flex: 1; min-width: 240px; display: flex; gap: 10px; align-items: center; padding: 14px; border-radius: var(--r-m); border: 1px solid var(--line); }
.demo-btn { padding: 10px 16px; border-radius: var(--r-m); color: #FFFFFF; font-weight: 600; font-size: 14px; }
.demo-tag { padding: 4px 10px; border-radius: 999px; font-weight: 600; font-size: 13px; }
.row-btns { display: flex; gap: 10px; flex-wrap: wrap; justify-content: flex-end; }
.row { display: flex; align-items: center; gap: 10px; padding: 8px 0; }
.ico { color: var(--sea-deep); flex: none; }
.grow { flex: 1; font-weight: 500; }
.del { color: var(--alert); }
.ret { max-width: 260px; }
.start { justify-self: start; }
</style>
