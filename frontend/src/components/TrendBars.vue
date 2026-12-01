<script setup>
import { ref, computed } from 'vue'

// Une série dans le temps : barres fines, une couleur, valeur au survol, dernière valeur étiquetée,
// et un tableau des chiffres pour qui ne lit pas le graphique.
const props = defineProps({
  title: { type: String, required: true },
  points: { type: Array, required: true }, // [{ label, value, display }]
  max: { type: Number, default: null },
})
const hover = ref(null)
const top = computed(() => props.max ?? Math.max(1, ...props.points.map((p) => p.value)))
const last = computed(() => props.points[props.points.length - 1])
</script>

<template>
  <figure class="trend">
    <figcaption class="t-head">
      <span class="t-title">{{ title }}</span>
      <span v-if="last" class="t-last">{{ last.display }}</span>
    </figcaption>
    <div class="plot" role="img" :aria-label="`${title} : ` + points.map((p) => `${p.label} ${p.display}`).join(', ')">
      <div v-for="(p, i) in points" :key="i" class="col" @pointerenter="hover = i" @pointerleave="hover = null" @focus="hover = i" @blur="hover = null" tabindex="0">
        <span v-if="hover === i" class="tip" role="tooltip">{{ p.label }} : {{ p.display }}</span>
        <span class="bar" :class="{ dim: hover !== null && hover !== i }" :style="{ height: `${Math.max(p.value > 0 ? 2 : 0, (p.value / top) * 100)}%` }" />
      </div>
    </div>
    <div class="axis"><span>{{ points[0]?.label }}</span><span>{{ last?.label }}</span></div>
    <details class="table">
      <summary>Voir les chiffres</summary>
      <table>
        <tbody><tr v-for="(p, i) in points" :key="i"><th scope="row">{{ p.label }}</th><td class="data">{{ p.display }}</td></tr></tbody>
      </table>
    </details>
  </figure>
</template>

<style scoped>
.trend { margin: 0; padding: 16px; display: grid; gap: 10px; }
.t-head { display: flex; justify-content: space-between; align-items: baseline; gap: 12px; }
.t-title { font-weight: 650; color: var(--ink); }
.t-last { white-space: nowrap; font-size: 20px; font-weight: 650; color: var(--ink); font-variant-numeric: tabular-nums; }
.plot { height: 148px; padding-top: 28px; display: flex; align-items: flex-end; gap: 2px; border-bottom: 1px solid var(--line); }
.col { position: relative; flex: 1; height: 100%; display: flex; align-items: flex-end; justify-content: center; outline: none; }
.col:focus-visible { box-shadow: inset 0 0 0 2px var(--sea-deep); border-radius: 4px; }
.bar { width: 100%; max-width: 28px; background: var(--sea-deep); border-radius: 4px 4px 0 0; transition: opacity 120ms ease; }
.bar.dim { opacity: .35; }
.tip { position: absolute; bottom: calc(100% + 6px); left: 50%; transform: translateX(-50%); white-space: nowrap; z-index: 2;
  padding: 4px 8px; border-radius: var(--r-s); background: var(--ink); color: var(--sand); font-size: 12px; font-weight: 500; pointer-events: none; }
.axis { display: flex; justify-content: space-between; font-size: 12px; color: var(--ink-soft); }
.table summary { cursor: pointer; font-size: 13px; color: var(--sea-deep); min-height: 32px; display: flex; align-items: center; }
.table table { width: 100%; border-collapse: collapse; font-size: 13px; margin-top: 4px; }
.table th, .table td { padding: 4px 0; border-bottom: 1px solid var(--line); text-align: left; font-weight: 400; }
.table td { text-align: right; }
</style>
