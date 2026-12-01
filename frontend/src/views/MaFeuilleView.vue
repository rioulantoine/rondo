<script setup>
import { ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../api'
import { time } from '../format'
import { toast } from '../toast'
import SignaturePad from '../components/SignaturePad.vue'

const router = useRouter()
const d = ref(null)
const signature = ref(null)
const busy = ref(false)
const h = (min) => `${Math.floor(min / 60)} h${min % 60 ? String(min % 60).padStart(2, '0') : ''}`
const dayLabel = (s) => new Date(s + 'T12:00:00').toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' })

onMounted(async () => {
  try {
    d.value = await api('/feuilles/moi')
  } catch (e) {
    toast(e.message, 'alert')
  }
})

async function sign() {
  busy.value = true
  try {
    await api('/feuilles/signature', { method: 'POST', body: { signature: signature.value } })
    toast('Feuille signée. Le responsable va la contresigner.')
    router.replace('/')
  } catch (e) {
    toast(e.message, 'alert')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="stack">
    <h1>Ma feuille d’heures</h1>
    <div v-if="!d" class="skeleton sk" aria-busy="true" />
    <p v-else-if="!d.pending" class="muted">Aucune feuille n’attend ta signature.</p>
    <template v-else>
      <p class="muted">{{ d.label }}. Vérifie tes heures puis signe. En cas d’erreur, parle-en au responsable avant de signer.</p>
      <div class="panel">
        <ul class="register">
          <li v-for="day in d.me?.days || []" :key="day.date" class="day">
            <span class="d-name">{{ dayLabel(day.date) }}</span>
            <span class="caption">{{ day.first ? `De ${time(day.first)} à ${day.last ? time(day.last) : '…'}` : 'Journée travaillée' }}{{ day.pauseMin ? `, ${day.pauseMin} min de pause` : '' }}</span>
            <span class="data total">{{ h(day.workedMin) }}</span>
          </li>
        </ul>
        <p class="sum">Total de la semaine <span class="data">{{ h(d.me?.totalMin || 0) }}</span></p>
      </div>
      <div class="field"><span class="label">Ta signature</span><SignaturePad @change="(s) => (signature = s)" /></div>
      <button class="btn btn-primary btn-block" :disabled="busy || !signature" @click="sign">Signer ma feuille</button>
    </template>
  </div>
</template>

<style scoped>
.sk { height: 240px; }
.day { display: grid; grid-template-columns: 1fr auto; gap: 2px 12px; padding: 12px 16px; }
.d-name { font-weight: 500; }
.d-name::first-letter { text-transform: uppercase; }
.day .caption { grid-column: 1; }
.total { grid-row: 1 / 3; grid-column: 2; align-self: center; font-weight: 600; }
.sum { display: flex; justify-content: space-between; padding: 14px 16px; border-top: 1px solid var(--line); font-weight: 650; background: var(--sand-dark); }
</style>
