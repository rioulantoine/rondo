<script setup>
import { ref, reactive, onMounted } from 'vue'
import { Plus, Printer } from 'lucide-vue-next'
import { api } from '../api'
import { toast } from '../toast'

// Les 14 allergènes à déclarer (règlement INCO), mêmes identifiants que la v1
const ALLERGENES = [
  ['gluten', 'Gluten'], ['crustaces', 'Crustacés'], ['oeufs', 'Œufs'], ['poissons', 'Poissons'], ['arachides', 'Arachides'],
  ['soja', 'Soja'], ['lait', 'Lait'], ['fruitsacoque', 'Fruits à coque'], ['celeri', 'Céleri'], ['moutarde', 'Moutarde'],
  ['sesame', 'Sésame'], ['sulfites', 'Sulfites'], ['lupin', 'Lupin'], ['mollusques', 'Mollusques'],
]
const LABEL = Object.fromEntries(ALLERGENES)

const dishes = ref(null)
const form = ref(null)
const busy = ref(false)

onMounted(async () => {
  try {
    dishes.value = (await api('/allergenes')).dishes
  } catch (e) {
    toast(e.message, 'alert')
  }
})

const edit = (d) => (form.value = reactive({ id: d?.id || null, name: d?.name || '', notes: d?.notes || '', allergens: [...(d?.allergens || [])] }))

async function persist(list, message) {
  busy.value = true
  try {
    dishes.value = (await api('/allergenes', { method: 'PUT', body: { dishes: list } })).dishes
    form.value = null
    toast(message)
  } catch (e) {
    toast(e.message, 'alert')
  } finally {
    busy.value = false
  }
}
const save = () => persist(form.value.id ? dishes.value.map((d) => (d.id === form.value.id ? form.value : d)) : [...dishes.value, form.value], 'Plat enregistré.')
const print = () => window.print()
const remove = () => confirm(`Retirer « ${form.value.name} » de la fiche ?`) && persist(dishes.value.filter((d) => d.id !== form.value.id), 'Plat retiré.')
</script>

<template>
  <section class="stack">
    <div class="tools">
      <button class="btn btn-primary" @click="edit()"><Plus :size="20" :stroke-width="1.7" /> Ajouter un plat</button>
      <button v-if="dishes?.length" class="btn btn-secondary" @click="print"><Printer :size="20" :stroke-width="1.7" /> Imprimer la fiche</button>
    </div>

    <form v-if="form" class="panel pad stack" @submit.prevent="save">
      <label class="field"><span class="label">Plat</span><input v-model="form.name" class="input" maxlength="120" required /></label>
      <fieldset class="all">
        <legend class="label">Allergènes présents</legend>
        <label v-for="[id, l] in ALLERGENES" :key="id" class="chip" :class="{ on: form.allergens.includes(id) }">
          <input v-model="form.allergens" type="checkbox" :value="id" class="visually-hidden" /> {{ l }}
        </label>
      </fieldset>
      <label class="field"><span class="label">Précision (traces, variante sans…)</span><input v-model="form.notes" class="input" maxlength="300" /></label>
      <div class="row-btns">
        <button v-if="form.id" type="button" class="btn btn-danger" @click="remove">Retirer</button>
        <span class="grow" />
        <button type="button" class="btn btn-secondary" @click="form = null">Annuler</button>
        <button class="btn btn-primary" :disabled="busy">Enregistrer</button>
      </div>
    </form>

    <div class="panel sheet">
      <h2 class="print-title">Allergènes de la carte</h2>
      <ul v-if="dishes?.length" class="register">
        <li v-for="d in dishes" :key="d.id">
          <button class="dish" @click="edit(d)">
            <span class="name">{{ d.name }}</span>
            <span class="tags">
              <span v-for="a in d.allergens" :key="a" class="state state-warn">{{ LABEL[a] || a }}</span>
              <span v-if="!d.allergens.length" class="state state-ok">Aucun des 14 allergènes</span>
            </span>
            <span v-if="d.notes" class="caption">{{ d.notes }}</span>
          </button>
        </li>
      </ul>
      <p v-else-if="dishes" class="muted empty">Ajoute les plats de la carte pour pouvoir informer les clients sur les 14 allergènes à déclarer.</p>
      <p class="caption legal">Information sur les 14 allergènes majeurs (règlement européen INCO n° 1169/2011). Demande au personnel en cas de doute.</p>
    </div>
  </section>
</template>

<style scoped>
.tools { display: flex; gap: 10px; flex-wrap: wrap; }
.pad { padding: 16px; }
.all { border: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; gap: 8px; }
.all legend { margin-bottom: 8px; }
.chip { min-height: 40px; display: inline-flex; align-items: center; padding: 0 14px; border-radius: 999px; border: 1px solid var(--line); background: var(--sand); font-size: 14px; font-weight: 500; cursor: pointer; }
.chip.on { background: var(--warn-bg); border-color: var(--warn); color: var(--warn); }
.chip:focus-within { outline: 2px solid var(--sea-deep); outline-offset: 2px; }
.row-btns { display: flex; gap: 10px; flex-wrap: wrap; }
.grow { flex: 1; }
.sheet { padding: 4px 16px 12px; }
.print-title { padding-top: 14px; font-size: 16px; }
.dish { width: 100%; display: grid; gap: 6px; justify-items: start; padding: 14px 0; border: none; background: none; text-align: left; color: var(--ink); }
.name { font-weight: 600; }
.tags { display: flex; flex-wrap: wrap; gap: 6px; }
.empty { padding: 8px 0; }
.legal { margin-top: 8px; }
@media print {
  .tools, form { display: none !important; }
  .sheet { border: none; }
}
</style>
