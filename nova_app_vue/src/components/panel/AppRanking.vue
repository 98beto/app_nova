<script setup lang="ts">
import AppIcon from '@/components/store/AppIcon.vue'
import type { StoreApplication } from '@/types/store'
withDefaults(
  defineProps<{
    applications: StoreApplication[]
    to: (application: StoreApplication) => string
    value: (application: StoreApplication) => string
    empty?: string
  }>(),
  { empty: 'Aún no hay datos suficientes.' },
)
</script>
<template>
  <p v-if="!applications.length" class="store-muted store-small">{{ empty }}</p>
  <ol v-else class="store-ranking">
    <li v-for="(app, index) in applications" :key="app.id" class="store-panel">
      <RouterLink :to="to(app)">
        <span class="store-rank">{{ index + 1 }}</span>
        <AppIcon :url="app.icon_url" :name="app.name" :id="app.id" />
        <span class="store-ranking-name">
          <strong>{{ app.name }}</strong>
          <small>{{ app.category.name }} · {{ app.developer.company_name }}</small>
        </span>
        <span class="store-ranking-value">{{ value(app) }}</span>
      </RouterLink>
    </li>
  </ol>
</template>
