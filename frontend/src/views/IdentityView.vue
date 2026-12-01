<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { ChevronLeft, KeyRound } from 'lucide-vue-next'
import { api, session, setSession } from '../api'
import PinPad from '../components/PinPad.vue'
import RondoLogo from '../components/RondoLogo.vue'
import AppAvatar from '../components/AppAvatar.vue'

const router = useRouter()
const people = ref(null)
const loadError = ref('')
const chosen = ref(null) // membre, ou 'owner'
const busy = ref(false)
const error = ref('')
const ownerPwd = ref('')

const POSTES = { cuisine: 'Cuisine', salle: 'Salle', bar: 'Bar', ouvfer: 'Ouverture et caisse' }
const firstName = computed(() => (chosen.value && chosen.value !== 'owner' ? chosen.value.name.split(' ')[0] : ''))

onMounted(async () => {
  try {
    people.value = await api('/identities')
  } catch (e) {
    loadError.value = e.message
  }
})

function choose(p) {
  chosen.value = p
  error.value = ''
  ownerPwd.value = ''
}

async function identify(body) {
  busy.value = true
  error.value = ''
  try {
    setSession(await api('/identity', { method: 'POST', body }))
    router.replace('/')
  } catch (e) {
    error.value = e.message
  } finally {
    busy.value = false
  }
}

async function logout() {
  await api('/logout', { method: 'POST' }).catch(() => {})
  setSession({ restaurant: null, person: null })
  router.replace('/connexion')
}
</script>

<template>
  <main class="who">
    <header class="top">
      <button v-if="chosen" class="back" @click="chosen = null"><ChevronLeft :size="20" :stroke-width="1.7" /> Retour</button>
      <RondoLogo v-else :size="22" />
      <button class="switch" @click="logout">Changer d’établissement</button>
    </header>

    <!-- 1. choix de la personne -->
    <section v-if="!chosen" class="body">
      <div class="intro">
        <p class="resto">{{ session.restaurant?.name }}</p>
        <h1>Qui es-tu ?</h1>
      </div>

      <p v-if="loadError" class="error-text" role="alert">{{ loadError }}</p>
      <ul v-else class="people" :aria-busy="!people">
        <template v-if="!people">
          <li v-for="i in 4" :key="i" class="tile skeleton" aria-hidden="true" />
        </template>
        <li v-for="p in people" :key="p.id">
          <button class="tile" @click="choose(p)">
            <AppAvatar :name="p.name" :photo="p.photo" :size="72" />
            <span class="name">{{ p.name }}</span>
            <span class="role">{{ p.postes.map((x) => POSTES[x] || x).join(', ') || 'Équipe' }}</span>
          </button>
        </li>
        <li>
          <button class="tile owner" @click="choose('owner')">
            <span class="key"><KeyRound :size="28" :stroke-width="1.6" /></span>
            <span class="name">Responsable</span>
            <span class="role">Mot de passe de l’établissement</span>
          </button>
        </li>
      </ul>
      <p v-if="people && !people.length" class="muted empty">Personne dans l’équipe pour l’instant. Entre en responsable pour ajouter les premières fiches.</p>
    </section>

    <!-- 2. code PIN -->
    <section v-else-if="chosen !== 'owner'" class="body focus">
      <AppAvatar :name="chosen.name" :photo="chosen.photo" :size="96" />
      <h1>Bonjour {{ firstName }}</h1>
      <p class="muted">Entre ton code à 4 chiffres.</p>
      <PinPad :busy="busy" :error="error" @complete="(pin) => identify({ memberId: chosen.id, pin })" />
    </section>

    <!-- 3. responsable -->
    <section v-else class="body focus">
      <span class="key big"><KeyRound :size="36" :stroke-width="1.6" /></span>
      <h1>Accès responsable</h1>
      <p class="muted">Ressaisis le mot de passe de l’établissement.</p>
      <form class="owner-form" @submit.prevent="identify({ owner: true, password: ownerPwd })">
        <label class="field">
          <span class="label">Mot de passe</span>
          <input v-model="ownerPwd" class="input" type="password" autocomplete="current-password" autofocus />
        </label>
        <p v-if="error" class="error-text" role="alert">{{ error }}</p>
        <button class="btn btn-primary btn-block" :disabled="busy || !ownerPwd">{{ busy ? 'Un instant…' : 'Entrer' }}</button>
      </form>
    </section>
  </main>
</template>

<style scoped>
.who { min-height: 100svh; display: grid; grid-template-rows: auto 1fr; background: var(--bg); }
.top { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: calc(12px + env(safe-area-inset-top)) 20px 12px; }
.back, .switch { min-height: 44px; display: inline-flex; align-items: center; gap: 4px; padding: 0 4px; border: none; background: none; font-size: 15px; font-weight: 500; }
.back { color: var(--sea-deep); margin-left: -8px; }
.switch { color: var(--ink-soft); }
@media (hover: hover) and (pointer: fine) { .switch:hover { color: var(--sea-deep); } }

.body { width: 100%; max-width: 820px; margin: 0 auto; padding: 24px 20px calc(40px + env(safe-area-inset-bottom)); display: grid; align-content: center; gap: 32px; }
.intro { text-align: center; display: grid; gap: 6px; }
.resto { font-size: 15px; font-weight: 600; color: var(--accent-deep); }
.intro h1 { font-size: clamp(30px, 4.4vw, 40px); line-height: 1.1; }

.people { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(auto-fill, minmax(156px, 1fr)); gap: 14px; }
.tile {
  width: 100%; min-height: 188px; display: grid; justify-items: center; align-content: center; gap: 6px; padding: 22px 12px 18px;
  text-align: center; color: var(--ink); background: var(--sand); border: 1px solid var(--line); border-radius: var(--r-xl);
  transition: border-color 160ms ease, transform 160ms var(--ease-out);
}
.tile:active { transform: scale(.97); }
@media (hover: hover) and (pointer: fine) { .tile:hover { border-color: var(--sea-deep); } }
.tile .avatar, .tile .key { margin-bottom: 8px; }
.name { font-weight: 650; font-size: 17px; line-height: 22px; }
.role { font-size: 13px; line-height: 18px; color: var(--ink-soft); }
.key { width: 72px; height: 72px; border-radius: 50%; display: grid; place-items: center; background: var(--sea-deep); color: var(--on-sea); }
.owner { background: color-mix(in srgb, var(--sea-deep) 5%, var(--sand)); border-style: dashed; }
.skeleton { min-height: 188px; border-radius: var(--r-xl); }
.empty { text-align: center; }

.focus { justify-items: center; text-align: center; gap: 10px; align-content: center; }
.focus h1 { margin-top: 10px; }
.focus .muted { margin-bottom: 18px; }
.key.big { width: 96px; height: 96px; }
.owner-form { width: 100%; max-width: 340px; display: grid; gap: 14px; text-align: left; }
</style>
