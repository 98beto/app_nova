<script setup lang="ts">
import { computed, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useStore } from '@/stores/store'
import { dateLabel, money, statusLabels } from '@/lib/store'
import StoreShell from '@/components/store/StoreShell.vue'
import StoreState from '@/components/store/StoreState.vue'
import StoreIcon from '@/components/store/StoreIcon.vue'
import ApplicationPresentation from '@/components/store/ApplicationPresentation.vue'
import ReviewCycle from '@/components/panel/ReviewCycle.vue'
const store = useStore()
const route = useRoute()
const app = computed(() => store.developerDetail.data?.application)
const editable = computed(() => !!store.developerDetail.data?.editable)
const live = computed(() => app.value?.status === 'approved' && !!app.value.published_at)
function load() {
  return store.loadDeveloperDetail(String(route.params.id))
}
watch(() => route.params.id, load, { immediate: true })
</script>
<template>
  <StoreShell title="Tu aplicación" subtitle="Estado de revisión, rendimiento y detalles."
    ><RouterLink class="store-back" to="/developer/dashboard"
      >← Volver a mis aplicaciones</RouterLink
    ><StoreState
      :loading="store.developerDetail.loading"
      :error="store.developerDetail.error"
      @retry="load"
    /><template v-if="app && !store.developerDetail.loading"
      ><p
        v-if="route.query.published === '1' || route.query.resubmitted === '1'"
        class="store-success store-panel"
        role="status"
      >
        Tu aplicación se envió a revisión. Te avisaremos con su estado aquí.
      </p>
      <section class="store-publication-status store-panel">
        <div>
          <p class="store-eyebrow">ESTADO ACTUAL</p>
          <h2>{{ statusLabels[app.status] }}</h2>
          <p class="store-muted">
            {{
              live
                ? `Publicada el ${dateLabel(app.published_at)} · ${app.downloads_count.toLocaleString('es')} descargas · ${money(app.gross_revenue ?? '0')} brutos / ${money(app.net_revenue ?? '0')} netos`
                : app.status === 'pending_review'
                  ? 'Un administrador revisará tu envío antes de publicarlo.'
                  : 'Esta aplicación no está publicada en el catálogo.'
            }}
          </p>
        </div>
        <RouterLink v-if="live" :to="`/store/${app.id}`" class="store-button"
          >Ver en la tienda →</RouterLink
        ><RouterLink
          v-else-if="editable"
          :to="`/developer/applications/${app.id}/edit`"
          class="store-button"
          ><StoreIcon name="edit" />Editar y reenviar</RouterLink
        >
      </section>
      <section class="store-section">
        <div class="store-section-heading"><h2>Ciclo de revisión</h2></div>
        <ReviewCycle :application="app" />
      </section>
      <ApplicationPresentation :application="app" own
        ><template #action
          ><span class="store-badge" :class="`store-status-${app.status}`">{{
            statusLabels[app.status]
          }}</span></template
        ></ApplicationPresentation
      ></template
    ></StoreShell
  >
</template>
