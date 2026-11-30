<script setup lang="ts">
import { computed } from 'vue'
import type { StoreApplication } from '@/types/store'
const props = defineProps<{ application: StoreApplication }>()
const dateTime = (value: string | null) =>
  value
    ? new Intl.DateTimeFormat('es', {
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
      }).format(new Date(value))
    : '—'
const steps = computed(() => {
  const app = props.application
  const approved = app.status === 'approved'
  const stopped = app.status === 'rejected' || app.status === 'unpublished'
  return [
    {
      key: 'sent',
      label: 'ENVIADA',
      badge: '',
      text: dateTime(app.submitted_at),
      reason: false,
      state: app.submitted_at ? 'done' : '',
    },
    {
      key: 'review',
      label: 'EN REVISIÓN',
      badge: 'store-status-pending_review',
      text: 'Control de calidad del administrador',
      reason: false,
      state: app.status === 'pending_review' ? 'current' : approved || stopped ? 'done' : '',
    },
    {
      key: 'approved',
      label: 'APROBADA',
      badge: 'store-status-approved',
      text: approved ? dateTime(app.reviewed_at) : 'Lista para publicar',
      reason: false,
      state: approved ? 'done' : '',
    },
    {
      key: 'published',
      label: 'PUBLICADA',
      badge: 'store-status-approved',
      text: 'Visible en AppNova',
      reason: false,
      state: approved && app.published_at ? 'done' : '',
    },
    {
      key: 'rejected',
      label: app.status === 'unpublished' ? 'DESPUBLICADA' : 'RECHAZADA',
      badge: 'store-status-rejected',
      text: stopped
        ? `Motivo: ${app.rejection_reason ?? 'sin detalle'}`
        : 'Si se rechaza, verás aquí el motivo',
      reason: stopped,
      state: stopped ? 'error' : '',
    },
  ]
})
</script>
<template>
  <div class="store-state-cards" aria-label="Ciclo de revisión">
    <article
      v-for="step in steps"
      :key="step.key"
      class="store-panel store-state-card"
      :class="step.state ? `store-state-card-${step.state}` : ''"
      :aria-current="step.state === 'current' ? 'step' : undefined"
    >
      <span class="store-badge" :class="step.badge">{{ step.label }}</span>
      <span :class="{ 'store-cycle-reason': step.reason }">{{ step.text }}</span>
    </article>
  </div>
</template>
