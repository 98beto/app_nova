<script setup lang="ts">
import { computed } from 'vue'
const props = defineProps<{
  bars: { label: string; value: number; title: string }[]
  label: string
}>()
const max = computed(() => Math.max(1, ...props.bars.map((bar) => bar.value)))
</script>
<template>
  <div class="store-chart" role="img" :aria-label="label">
    <div
      v-for="(bar, index) in bars"
      :key="`${bar.label}-${index}`"
      class="store-chart-bar"
      :class="{ 'store-chart-bar-active': index === bars.length - 1 }"
      :title="bar.title"
    >
      <span :style="{ height: `${(bar.value / max) * 100}%` }" />
      <small>{{ bar.label }}</small>
    </div>
  </div>
</template>
