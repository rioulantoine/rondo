<script setup>
import { ref, onMounted } from 'vue'
import { Printer } from 'lucide-vue-next'
import { api } from '../api'
import { toast } from '../toast'

// Registre unique du personnel (article L1221-13 du Code du travail), tiré des fiches de l'équipe.
const members = ref(null)
const d = (s) => (s ? new Date(s + 'T12:00:00').toLocaleDateString('fr-FR') : '')
const sex = { F: 'Femme', M: 'Homme' }
onMounted(async () => {
  try {
    members.value = (await api('/equipe')).members
  } catch (e) {
    toast(e.message, 'alert')
  }
})
const print = () => window.print()
</script>

<template>
  <div class="stack">
    <div class="head">
      <h1>Registre du personnel</h1>
      <button class="btn btn-secondary" @click="print"><Printer :size="20" :stroke-width="1.7" /> Imprimer</button>
    </div>
    <p class="muted intro">Les informations viennent des fiches de l’équipe. Les cases vides sont à compléter dans chaque fiche.</p>
    <div v-if="!members" class="skeleton sk" aria-busy="true" />
    <div v-else class="panel scroll">
      <table>
        <thead>
          <tr><th>Nom</th><th>Nationalité</th><th>Naissance</th><th>Sexe</th><th>Emploi</th><th>Qualification</th><th>Contrat</th><th>Entrée</th><th>Sortie</th><th>Contact d’urgence</th></tr>
        </thead>
        <tbody>
          <tr v-for="m in members" :key="m.id">
            <th scope="row">{{ m.name }}</th>
            <td>{{ m.nationality }}</td>
            <td class="data">{{ d(m.dateOfBirth) }}</td>
            <td>{{ sex[m.sex] }}</td>
            <td>{{ m.jobTitle }}</td>
            <td>{{ m.qualification }}</td>
            <td>{{ m.contractType }}</td>
            <td class="data">{{ d(m.startDate) }}</td>
            <td class="data">{{ d(m.endDate) }}</td>
            <td>{{ [m.emergencyContactName, m.emergencyContactPhone].filter(Boolean).join(', ') }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>

<style scoped>
.head { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
.intro { max-width: 60ch; }
.sk { height: 200px; }
.scroll { overflow-x: auto; }
table { width: 100%; min-width: 900px; border-collapse: collapse; font-size: 14px; }
th, td { padding: 10px 12px; text-align: left; border-bottom: 1px solid var(--line); vertical-align: top; }
thead th { font-weight: 600; color: var(--ink-soft); font-size: 13px; background: var(--sand-dark); }
tbody th { font-weight: 600; }
tbody tr:last-child > * { border-bottom: none; }
@media print { .head button, .intro { display: none; } table { min-width: 0; font-size: 11px; } }
</style>
