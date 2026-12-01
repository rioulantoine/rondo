<script setup>
import { ref, onMounted } from 'vue'
import { ChevronLeft } from 'lucide-vue-next'
import { api } from '../api'
import { toast } from '../toast'

const DAYS = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche']
const d = ref(null)
const day = ref(0)
const busy = ref(false)

onMounted(async () => {
  try {
    d.value = await api('/planning/modele')
  } catch (e) {
    toast(e.message, 'alert')
  }
})

async function save() {
  busy.value = true
  try {
    d.value.template = (await api('/planning/modele', { method: 'PUT', body: { template: d.value.template } })).template
    toast('Modèle enregistré.')
  } catch (e) {
    toast(e.message, 'alert')
  } finally {
    busy.value = false
  }
}
function copyToAll() {
  const src = JSON.stringify(d.value.template[day.value])
  for (let i = 0; i < 7; i++) if (i !== day.value) d.value.template[i] = JSON.parse(src)
  toast(`${DAYS[day.value]} copié sur toute la semaine. Pense à enregistrer.`)
}
</script>

<template>
  <div class="stack">
    <RouterLink to="/planning" class="back"><ChevronLeft :size="18" :stroke-width="1.7" /> Planning</RouterLink>
    <h1>Semaine type</h1>
    <p class="muted intro">Pour chaque jour, combien de personnes il faut par espace et par moment. La génération du planning part de ce modèle.</p>

    <div v-if="!d" class="skeleton sk" aria-busy="true" />
    <template v-else>
      <div class="tabs" role="tablist">
        <button v-for="(l, i) in DAYS" :key="l" role="tab" class="tab" :class="{ on: day === i, closed: d.template[i].closed }" :aria-selected="day === i" @click="day = i">{{ l.slice(0, 3) }}</button>
      </div>

      <div class="panel pad stack">
        <label class="check"><input v-model="d.template[day].closed" type="checkbox" /> Établissement fermé le {{ DAYS[day].toLowerCase() }}</label>
        <template v-if="!d.template[day].closed">
          <section v-for="(sl, sk) in d.spaces" :key="sk" class="space">
            <h2>{{ sl }}</h2>
            <div v-for="(pl, pk) in d.periods" :key="pk" class="slot">
              <span class="p">{{ pl }}</span>
              <label><span class="visually-hidden">Début</span><input v-model="d.template[day][sk][pk].start" type="time" class="input" /></label>
              <label><span class="visually-hidden">Fin</span><input v-model="d.template[day][sk][pk].end" type="time" class="input" /></label>
              <label class="n"><input v-model.number="d.template[day][sk][pk].count" type="number" min="0" max="20" class="input" :aria-label="`Nombre de personnes, ${sl}, ${pl}`" /><span class="caption">pers.</span></label>
            </div>
          </section>
        </template>
      </div>

      <div class="row-btns">
        <button class="btn btn-secondary" @click="copyToAll">Copier ce jour sur la semaine</button>
        <span class="grow" />
        <button class="btn btn-primary" :disabled="busy" @click="save">Enregistrer le modèle</button>
      </div>
    </template>
  </div>
</template>

<style scoped>
.back { display: inline-flex; align-items: center; gap: 4px; color: var(--ink-soft); text-decoration: none; font-size: 14px; justify-self: start; min-height: 32px; margin-bottom: -8px; }
.intro { max-width: 60ch; }
.sk { height: 300px; }
.tabs { display: flex; gap: 4px; padding: 4px; background: var(--sand-dark); border: 1px solid var(--line); border-radius: var(--r-m); }
.tab { flex: 1; min-height: 44px; border: none; border-radius: var(--r-s); background: transparent; color: var(--ink-soft); font-weight: 500; }
.tab.on { background: var(--sand); color: var(--sea-deep); font-weight: 650; box-shadow: 0 1px 2px rgb(28 42 74 / .08); }
.tab.closed { text-decoration: line-through; }
.pad { padding: 16px; }
.space h2 { font-size: 16px; margin-bottom: 8px; }
.space + .space { border-top: 1px solid var(--line); padding-top: 14px; }
.slot { display: grid; grid-template-columns: 1fr 110px 110px 96px; gap: 8px; align-items: center; padding: 4px 0; }
.p { font-size: 14px; }
.slot .input { min-height: 44px; padding: 8px 10px; }
.n { display: flex; align-items: center; gap: 6px; }
.row-btns { display: flex; gap: 10px; flex-wrap: wrap; }
.grow { flex: 1; }
@media (max-width: 560px) {
  .slot { grid-template-columns: 1fr 1fr 84px; }
  .p { grid-column: 1 / -1; font-weight: 500; }
}
</style>
