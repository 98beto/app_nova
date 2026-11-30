<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { usePanelStore } from '@/stores/panel'
import { statusLabels } from '@/lib/store'
import StoreShell from '@/components/store/StoreShell.vue'
import StoreState from '@/components/store/StoreState.vue'
import StoreIcon from '@/components/store/StoreIcon.vue'
import ApplicationPresentation from '@/components/store/ApplicationPresentation.vue'
import ReviewCycle from '@/components/panel/ReviewCycle.vue'
import type { ModerationInput } from '@/types/store'
const route = useRoute()
const panel = usePanelStore()
const bundle = computed(() => panel.adminApplication.data)
const reason = ref('')
function load() {
  panel.clearAction()
  return panel.loadAdminApplication(String(route.params.id))
}
watch(() => route.params.id, load, { immediate: true })
watch(
  () => bundle.value?.application.rejection_reason,
  (value) => {
    reason.value = value ?? ''
  },
  { immediate: true },
)
function decide(decision: ModerationInput['decision']) {
  if (!bundle.value) return
  void panel.moderate(bundle.value.application.id, {
    decision,
    reason: decision === 'approve' ? null : reason.value,
  })
}
</script>
<template>
  <StoreShell
    title="Revisión de aplicación"
    :subtitle="bundle ? `${bundle.developer.company_name} · ${bundle.developer.email}` : undefined"
    ><RouterLink
      class="store-back"
      :to="{
        path: '/admin/applications',
        query: { status: bundle?.application.status },
      }"
      >← Volver a la lista</RouterLink
    ><StoreState
      :loading="panel.adminApplication.loading"
      :error="panel.adminApplication.error"
      @retry="load" /><template v-if="bundle && !panel.adminApplication.loading"
      ><div class="store-two-col">
        <ApplicationPresentation :application="bundle.application" own
          ><template #action
            ><span class="store-badge" :class="`store-status-${bundle.application.status}`">{{
              statusLabels[bundle.application.status]
            }}</span></template
          ></ApplicationPresentation
        >
        <section class="store-panel store-decision">
          <h2>Decisión</h2>
          <label class="store-field"
            >Motivo para el desarrollador<textarea
              v-model="reason"
              rows="4"
              maxlength="2000"
              placeholder='Ej.: "La imagen 3 contiene texto promocional no permitido".'
              :aria-invalid="!!panel.fieldErrors.reason"
            />
          </label>
          <button
            v-if="['pending_review', 'unpublished'].includes(bundle.application.status)"
            type="button"
            class="store-button store-button-success"
            :disabled="panel.saving"
            @click="decide('approve')"
          >
            <StoreIcon name="check" />{{
              bundle.application.status === 'unpublished'
                ? 'Volver a publicar'
                : 'Aprobar aplicación'
            }}
          </button>
          <button
            v-if="bundle.application.status === 'pending_review'"
            type="button"
            class="store-button store-button-danger"
            :disabled="panel.saving"
            @click="decide('reject')"
          >
            <StoreIcon name="close" />Rechazar
          </button>
          <template v-if="bundle.application.status === 'approved'"
            ><RouterLink
              :to="`/store/${bundle.application.id}`"
              class="store-button store-button-secondary"
              >Ver en la tienda →</RouterLink
            ><button
              type="button"
              class="store-button store-button-danger"
              :disabled="panel.saving"
              @click="decide('unpublish')"
            >
              <StoreIcon name="close" />Despublicar
            </button></template
          >
          <p v-if="bundle.application.status === 'rejected'" class="store-muted store-small">
            Esperando a que el desarrollador corrija y reenvíe la aplicación.
          </p>
          <p class="store-decision-note">
            <strong>Motivo obligatorio al rechazar o despublicar.</strong><br />El desarrollador lo
            verá junto al estado de su aplicación.
          </p>
          <p v-if="panel.actionError" class="store-alert" role="alert">{{ panel.actionError }}</p>
        </section>
      </div>
      <section class="store-section">
        <div class="store-section-heading"><h2>Ciclo de revisión</h2></div>
        <ReviewCycle :application="bundle.application" />
      </section> </template
  ></StoreShell>
</template>
