<script setup>
import { computed } from 'vue'
import { initials } from '../api'
import { toneFor } from '../photo'

const props = defineProps({
  name: { type: String, default: '' },
  photo: { type: String, default: null },
  size: { type: Number, default: 40 },
})
const tone = computed(() => toneFor(props.name))
</script>

<template>
  <span class="avatar" :style="{ width: size + 'px', height: size + 'px', fontSize: Math.round(size * 0.36) + 'px', background: tone[0], color: tone[1] }">
    <img v-if="photo" :src="photo" alt="" />
    <span v-else aria-hidden="true">{{ initials(name) }}</span>
  </span>
</template>

<style scoped>
.avatar { display: inline-grid; place-items: center; flex: none; border-radius: 50%; overflow: hidden; font-weight: 650; letter-spacing: .01em; }
img { width: 100%; height: 100%; object-fit: cover; }
</style>
