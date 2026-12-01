<script setup>
import { ref, computed, onMounted } from 'vue'
import { Search, Gift } from 'lucide-vue-next'
import { api } from '../api'
import { day } from '../format'
import { toast } from '../toast'

const d = ref(null)
const q = ref('')
const open = ref(null)
const STATUS = { confirmee: 'Confirmée', arrivee: 'Arrivée', noshow: 'No-show', annulee: 'Annulée' }

async function load() {
  d.value = await api('/clients')
}
onMounted(() => load().catch((e) => toast(e.message, 'alert')))

const list = computed(() => {
  const s = q.value.trim().toLowerCase()
  return (d.value?.customers || []).filter((c) => !s || `${c.name} ${c.phone} ${c.email}`.toLowerCase().includes(s))
})

async function save(c, body, message) {
  try {
    await api(`/clients/${c.id}`, { method: 'PATCH', body })
    toast(message)
    await load()
  } catch (e) {
    toast(e.message, 'alert')
  }
}
</script>

<template>
  <section class="stack">
    <label class="search"><Search :size="18" :stroke-width="1.7" /><span class="visually-hidden">Chercher un client</span><input v-model="q" class="input" placeholder="Nom, téléphone ou e-mail" /></label>
    <div v-if="!d" class="skeleton" style="height: 200px" aria-busy="true" />
    <ul v-else-if="list.length" class="register panel list">
      <li v-for="c in list" :key="c.id">
        <button class="row" :aria-expanded="open === c.id" @click="open = open === c.id ? null : c.id">
          <span class="grow"><span class="name">{{ c.name }}</span><span class="caption">{{ [c.phone, c.email].filter(Boolean).join(', ') }}</span></span>
          <span v-if="c.loyalty?.eligible" class="state state-ok"><Gift :size="14" :stroke-width="2" /> {{ c.loyalty.reward || 'Récompense' }}</span>
          <span class="data count">{{ c.reservationCount }} résa.</span>
        </button>
        <div v-if="open === c.id" class="detail">
          <p v-if="c.loyalty" class="caption">Fidélité : {{ c.loyalty.progress }} sur {{ c.loyalty.required }} réservations.</p>
          <button v-if="c.loyalty?.eligible" class="btn btn-primary btn-sm" @click="save(c, { redeem: true }, 'Récompense offerte.')">Récompense offerte</button>
          <label class="field"><span class="label">Notes (allergies, préférences)</span>
            <textarea class="input" rows="2" maxlength="500" :value="c.notes" @change="save(c, { notes: $event.target.value }, 'Note enregistrée.')" />
          </label>
          <ul class="hist">
            <li v-for="(h, i) in (d.history[c.id] || []).slice().reverse()" :key="i" class="caption">{{ day(h.date) }} à {{ h.slot }}, {{ h.party }} pers., {{ STATUS[h.status]?.toLowerCase() }}</li>
          </ul>
        </div>
      </li>
    </ul>
    <p v-else class="muted">{{ q ? 'Aucun client ne correspond.' : 'Les clients apparaissent ici dès leur première réservation.' }}</p>
  </section>
</template>

<style scoped>
.search { position: relative; display: block; }
.search svg { position: absolute; left: 14px; top: 15px; color: var(--ink-soft); }
.search .input { padding-left: 40px; }
.list { overflow: hidden; }
.list > li { padding: 0 16px; }
.row { width: 100%; display: flex; align-items: center; gap: 10px; min-height: 64px; padding: 10px 0; border: none; background: none; text-align: left; color: var(--ink); flex-wrap: wrap; }
.grow { flex: 1; min-width: 0; display: grid; gap: 2px; }
.name { font-weight: 600; }
.count { color: var(--ink-soft); font-size: 14px; }
.detail { display: grid; gap: 10px; justify-items: start; padding: 0 0 14px; }
.detail .field { width: 100%; }
.hist { list-style: none; margin: 0; padding: 0; display: grid; gap: 2px; }
</style>
