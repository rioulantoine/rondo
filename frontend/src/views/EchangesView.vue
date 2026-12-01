<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { ChevronLeft, ArrowLeftRight } from 'lucide-vue-next'
import { api } from '../api'
import { day } from '../format'
import { toast } from '../toast'

const STATUS = {
  pending_target: ['En attente du collègue', 'warn'],
  pending_validation: ['En attente de validation', 'warn'],
  approved: ['Validé', 'ok'],
  declined_by_target: ['Refusé par le collègue', 'alert'],
  rejected: ['Refusé', 'alert'],
}
const d = ref(null)
const form = ref(null)
const busy = ref(false)

async function load() {
  d.value = await api('/echanges')
}
onMounted(() => load().catch((e) => toast(e.message, 'alert')))

const slot = (date, start, end) => (date ? `${day(date)} de ${start} à ${end}` : '')
const toAnswer = computed(() => (d.value?.swaps || []).filter((x) => x.status === 'pending_target' && x.targetName === d.value.me))
const toValidate = computed(() => (d.value?.validator ? d.value.swaps.filter((x) => x.status === 'pending_validation') : []))
const history = computed(() => (d.value?.swaps || []).filter((x) => !toAnswer.value.includes(x) && !toValidate.value.includes(x)).sort((a, b) => b.createdAt.localeCompare(a.createdAt)))
const theirShifts = computed(() => d.value?.colleagues.find((c) => c.name === form.value?.targetName)?.shifts || [])

function start() {
  form.value = reactive({ requesterShiftId: d.value.mine[0]?.id || '', targetName: d.value.colleagues[0]?.name || '', targetShiftId: '' })
}
async function send() {
  busy.value = true
  try {
    await api('/echanges', { method: 'POST', body: form.value })
    toast(`Demande envoyée à ${form.value.targetName}.`)
    form.value = null
    await load()
  } catch (e) {
    toast(e.message, 'alert')
  } finally {
    busy.value = false
  }
}
async function act(x, step, accept) {
  try {
    await api(`/echanges/${x.id}/${step}`, { method: 'POST', body: { accept } })
    toast(step === 'validation' ? (accept ? 'Échange validé, le planning est à jour.' : 'Échange refusé.') : accept ? 'Accepté. Un responsable doit encore valider.' : 'Demande refusée.')
    await load()
  } catch (e) {
    toast(e.message, 'alert')
  }
}
</script>

<template>
  <div class="stack">
    <RouterLink to="/planning" class="back"><ChevronLeft :size="18" :stroke-width="1.7" /> Planning</RouterLink>
    <h1>Échanges de créneaux</h1>
    <div v-if="!d" class="skeleton sk" aria-busy="true" />
    <template v-else>
      <button v-if="d.mine.length && !form" class="btn btn-primary start" @click="start"><ArrowLeftRight :size="20" :stroke-width="1.7" /> Proposer un échange</button>

      <form v-if="form" class="panel pad stack" @submit.prevent="send">
        <label class="field"><span class="label">Mon créneau</span>
          <select v-model="form.requesterShiftId" class="input"><option v-for="s in d.mine" :key="s.id" :value="s.id">{{ slot(s.date, s.start, s.end) }}</option></select>
        </label>
        <label class="field"><span class="label">Avec</span>
          <select v-model="form.targetName" class="input" @change="form.targetShiftId = ''"><option v-for="c in d.colleagues" :key="c.name">{{ c.name }}</option></select>
        </label>
        <label class="field"><span class="label">Son créneau en échange</span>
          <select v-model="form.targetShiftId" class="input">
            <option value="">Aucun : {{ form.targetName.split(' ')[0] }} reprend simplement le mien</option>
            <option v-for="s in theirShifts" :key="s.id" :value="s.id">{{ slot(s.date, s.start, s.end) }}</option>
          </select>
        </label>
        <div class="row-btns">
          <button type="button" class="btn btn-secondary" @click="form = null">Annuler</button>
          <button class="btn btn-primary grow" :disabled="busy || !form.requesterShiftId">Envoyer la demande</button>
        </div>
      </form>
      <p v-if="!d.mine.length && !d.validator" class="muted">Tu n’as pas de créneau publié à venir à échanger.</p>

      <section v-for="[t, list, step] in [['À valider', toValidate, 'validation'], ['On te demande', toAnswer, 'reponse']]" :key="t">
        <div v-if="list.length" class="panel list">
          <h2>{{ t }}</h2>
          <ul class="register">
            <li v-for="x in list" :key="x.id" class="sw">
              <p><strong>{{ x.requesterName }}</strong> cède son créneau du {{ slot(x.requesterDate, x.requesterStart, x.requesterEnd) }} à <strong>{{ x.targetName }}</strong><template v-if="x.targetShiftId">, contre celui du {{ slot(x.targetDate, x.targetStart, x.targetEnd) }}</template>.</p>
              <div class="row-btns">
                <button class="btn btn-secondary btn-sm" @click="act(x, step, false)">Refuser</button>
                <button class="btn btn-primary btn-sm" @click="act(x, step, true)">{{ step === 'validation' ? 'Valider' : 'Accepter' }}</button>
              </div>
            </li>
          </ul>
        </div>
      </section>

      <div v-if="history.length" class="panel list">
        <h2>Historique</h2>
        <ul class="register">
          <li v-for="x in history" :key="x.id" class="sw">
            <p>{{ x.requesterName }} vers {{ x.targetName }}, {{ slot(x.requesterDate, x.requesterStart, x.requesterEnd) }}</p>
            <span class="state" :class="`state-${STATUS[x.status]?.[1]}`">{{ STATUS[x.status]?.[0] || x.status }}</span>
          </li>
        </ul>
      </div>
    </template>
  </div>
</template>

<style scoped>
.back { display: inline-flex; align-items: center; gap: 4px; color: var(--ink-soft); text-decoration: none; font-size: 14px; justify-self: start; min-height: 32px; margin-bottom: -8px; }
.sk { height: 200px; }
.start { justify-self: start; }
.pad { padding: 16px; }
.list { padding: 4px 16px 4px; }
.list h2 { padding-top: 14px; font-size: 16px; }
.sw { display: grid; gap: 10px; justify-items: start; padding: 14px 0; }
.row-btns { display: flex; gap: 10px; flex-wrap: wrap; }
.grow { flex: 1; }
</style>
