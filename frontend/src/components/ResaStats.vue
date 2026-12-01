<script setup>
import { ref, onMounted } from 'vue'
import { api } from '../api'
import { day } from '../format'
import { toast } from '../toast'
import TrendBars from './TrendBars.vue'

const s = ref(null)
const DAYS = ['lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.', 'dim.']
onMounted(async () => {
  try {
    s.value = await api('/reservations/stats')
  } catch (e) {
    toast(e.message, 'alert')
  }
})
const pct = (n) => (s.value.total ? `${Math.round((100 * n) / s.value.total)} %` : '0 %')
</script>

<template>
  <section v-if="s" class="stack">
    <p class="caption">Du {{ day(s.from) }} au {{ day(s.to) }}, 30 derniers jours.</p>
    <dl class="tiles">
      <div class="panel tile"><dt>Réservations</dt><dd class="data">{{ s.total }}</dd><span class="caption">dont {{ s.online }} en ligne</span></div>
      <div class="panel tile"><dt>Couverts</dt><dd class="data">{{ s.covers }}</dd></div>
      <div class="panel tile"><dt>No-shows</dt><dd class="data">{{ s.noshow }}</dd><span class="caption">{{ pct(s.noshow) }} des réservations</span></div>
      <div class="panel tile"><dt>Annulations</dt><dd class="data">{{ s.cancelled }}</dd><span class="caption">{{ pct(s.cancelled) }} des réservations</span></div>
    </dl>
    <TrendBars class="panel" title="Couverts par jour de la semaine" :points="s.coversByWeekday.map((v, i) => ({ label: DAYS[i], value: v, display: `${v} couverts` }))" />
  </section>
  <div v-else class="skeleton" style="height: 200px" aria-busy="true" />
</template>

<style scoped>
.tiles { margin: 0; display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; }
.tile { padding: 14px 16px; display: grid; gap: 2px; }
dt { font-size: 14px; color: var(--ink-soft); }
dd { margin: 0; font-size: 28px; line-height: 34px; font-weight: 650; color: var(--ink); }
</style>
