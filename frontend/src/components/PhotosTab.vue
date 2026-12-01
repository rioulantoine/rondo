<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { Camera } from 'lucide-vue-next'
import { api } from '../api'
import { time, day } from '../format'
import { resizePhoto } from '../photo'
import { toast } from '../toast'

const props = defineProps({ sp: { type: String, required: true } })
const photos = ref(null)
const busy = ref(false)
const form = reactive({ open: false, dataUrl: '', caption: '', nc: false })
const resolving = ref(null)
const fix = reactive({ note: '', dataUrl: '' })
const month = ref('')

async function load() {
  const r = await api(`/registres/${props.sp}/photos`)
  photos.value = r.photos
  month.value = r.month
}
onMounted(() => load().catch((e) => toast(e.message, 'alert')))

const sorted = (l) => [...l].sort((a, b) => b.ts.localeCompare(a.ts))
const open = computed(() => sorted((photos.value || []).filter((p) => p.isNonConformity && p.status === 'ouverte')))
const others = computed(() => sorted((photos.value || []).filter((p) => !(p.isNonConformity && p.status === 'ouverte'))))

async function pick(e, target) {
  const file = e.target.files?.[0]
  e.target.value = ''
  if (!file) return
  try {
    target.dataUrl = (await resizePhoto(file)).full
  } catch (err) {
    toast(err.message, 'alert')
  }
}

async function save() {
  busy.value = true
  try {
    await api(`/registres/${props.sp}/photos`, { method: 'POST', body: { dataUrl: form.dataUrl, caption: form.caption, nc: form.nc } })
    toast(form.nc ? 'Non-conformité enregistrée.' : 'Photo enregistrée.')
    Object.assign(form, { open: false, dataUrl: '', caption: '', nc: false })
    await load()
  } catch (e) {
    toast(e.message, 'alert')
  } finally {
    busy.value = false
  }
}

async function resolve(p) {
  busy.value = true
  try {
    await api(`/registres/${props.sp}/photos/${p.id}/resolution?month=${month.value}`, { method: 'POST', body: { ...fix } })
    toast('Non-conformité levée.')
    resolving.value = null
    Object.assign(fix, { note: '', dataUrl: '' })
    await load()
  } catch (e) {
    toast(e.message, 'alert')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <section class="stack">
    <button v-if="!form.open" class="btn btn-primary" @click="form.open = true"><Camera :size="20" :stroke-width="1.7" /> Prendre une photo</button>
    <form v-else class="panel pad stack" @submit.prevent="save">
      <label class="shot" :class="{ has: form.dataUrl }">
        <img v-if="form.dataUrl" :src="form.dataUrl" alt="Aperçu de la photo" />
        <span v-else class="caption"><Camera :size="28" :stroke-width="1.6" /> Toucher pour photographier</span>
        <input type="file" accept="image/*" capture="environment" class="visually-hidden" @change="pick($event, form)" />
      </label>
      <label class="field"><span class="label">{{ form.nc ? 'Ce qui ne va pas' : 'Légende' }}</span><input v-model="form.caption" class="input" maxlength="300" /></label>
      <label class="check"><input v-model="form.nc" type="checkbox" /> C’est une non-conformité à corriger</label>
      <div class="row-btns">
        <button type="button" class="btn btn-secondary" @click="form.open = false">Annuler</button>
        <button class="btn btn-primary grow" :disabled="busy || !form.dataUrl">Enregistrer</button>
      </div>
    </form>

    <div v-if="!photos" class="skeleton sk" aria-busy="true" />
    <template v-else>
      <div v-if="open.length" class="panel pad">
        <h2>Non-conformités ouvertes</h2>
        <ul class="register">
          <li v-for="p in open" :key="p.id" class="bleed tone-alert item">
            <img :src="p.dataUrl" alt="" class="thumb" />
            <div class="txt">
              <span class="title">{{ p.caption }}</span>
              <span class="caption">{{ day(p.ts) }} à {{ time(p.ts) }}, par {{ p.staff }}</span>
              <span class="state state-alert">Ouverte</span>
              <form v-if="resolving === p.id" class="stack fix" @submit.prevent="resolve(p)">
                <label class="field"><span class="label">Ce qui a été fait</span><input v-model="fix.note" class="input" maxlength="300" /></label>
                <label class="btn btn-secondary btn-sm">{{ fix.dataUrl ? 'Photo ajoutée' : 'Photo après correction' }}<input type="file" accept="image/*" capture="environment" class="visually-hidden" @change="pick($event, fix)" /></label>
                <div class="row-btns">
                  <button type="button" class="btn btn-ghost btn-sm" @click="resolving = null">Annuler</button>
                  <button class="btn btn-primary btn-sm" :disabled="busy">Lever la non-conformité</button>
                </div>
              </form>
              <button v-else class="btn btn-secondary btn-sm lift" @click="resolving = p.id">Marquer comme corrigée</button>
            </div>
          </li>
        </ul>
      </div>

      <div class="panel pad">
        <h2>Photos du mois</h2>
        <ul v-if="others.length" class="grid">
          <li v-for="p in others" :key="p.id">
            <figure>
              <img :src="p.resolvedDataUrl || p.dataUrl" :alt="p.caption || 'Photo du registre'" />
              <figcaption>
                <span v-if="p.isNonConformity" class="state state-ok">Corrigée</span>
                <span class="cap">{{ p.caption || 'Sans légende' }}</span>
                <span class="caption">{{ day(p.ts) }}, {{ p.staff }}</span>
                <span v-if="p.resolvedNote" class="caption">Correction : {{ p.resolvedNote }}</span>
              </figcaption>
            </figure>
          </li>
        </ul>
        <p v-else class="muted empty">Aucune photo ce mois-ci. Photographie une livraison, un plan de travail ou un défaut à corriger.</p>
      </div>
    </template>
  </section>
</template>

<style scoped>
.pad { padding: 4px 16px 12px; overflow: hidden; }
.pad > h2 { padding-top: 14px; margin-bottom: 8px; font-size: 16px; }
.sk { height: 200px; }
.shot { display: grid; place-items: center; min-height: 180px; border: 1.5px dashed var(--line); border-radius: var(--r-l); cursor: pointer; overflow: hidden; background: var(--sand-dark); }
.shot.has { border-style: solid; }
.shot img { width: 100%; max-height: 320px; object-fit: cover; }
.shot .caption { display: grid; justify-items: center; gap: 6px; }
.row-btns { display: flex; gap: 10px; flex-wrap: wrap; }
.grow { flex: 1; }
.item { display: flex; gap: 12px; padding: 12px 16px; }
.thumb { width: 72px; height: 72px; border-radius: var(--r-m); object-fit: cover; flex: none; }
.txt { flex: 1; min-width: 0; display: grid; gap: 4px; justify-items: start; }
.title { font-weight: 600; }
.lift, .fix { margin-top: 6px; }
.fix { width: 100%; }
.grid { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 12px; }
figure { margin: 0; display: grid; gap: 6px; }
figure img { width: 100%; aspect-ratio: 4 / 3; object-fit: cover; border-radius: var(--r-m); border: 1px solid var(--line); }
figcaption { display: grid; gap: 2px; justify-items: start; }
.cap { font-size: 14px; font-weight: 500; }
.empty { padding: 4px 0 8px; }
</style>
