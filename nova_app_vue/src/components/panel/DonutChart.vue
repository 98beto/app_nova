<script setup lang="ts">
import { computed } from 'vue'
const props = withDefaults(defineProps<{ value: number; label: string; color?: string }>(), {
  color: '#276dff',
})
const circumference = 2 * Math.PI * 40
const filled = computed(() => (Math.min(100, Math.max(0, props.value)) / 100) * circumference)
</script>
<template>
  <figure class="store-donut">
    <span class="store-donut-value">
      <svg viewBox="0 0 100 100" aria-hidden="true">
        <circle cx="50" cy="50" r="40" fill="none" stroke="#eef2fa" stroke-width="12" />
        <circle
          cx="50"
          cy="50"
          r="40"
          fill="none"
          :stroke="color"
          stroke-width="12"
          stroke-linecap="round"
          :stroke-dasharray="`${filled} ${circumference}`"
        />
      </svg>
      <strong>{{ Math.round(value) }}%</strong>
    </span>
    <figcaption>{{ label }}</figcaption>
  </figure>
</template>
