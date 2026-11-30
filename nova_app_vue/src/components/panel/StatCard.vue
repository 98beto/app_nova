<script setup lang="ts">
import StoreIcon from '@/components/store/StoreIcon.vue'
defineProps<{ icon: string; tone?: string; value: string; label: string; trend?: string }>()
</script>
<template>
  <article class="store-panel">
    <span v-if="trend !== undefined" class="store-stat-trend">{{ trend }}</span>
    <span class="store-stat-icon" :class="tone"><StoreIcon :name="icon" /></span>
    <strong>{{ value }}</strong>
    <p>{{ label }}</p>
  </article>
</template>
