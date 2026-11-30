<script setup lang="ts">
import { computed, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useStore } from '@/stores/store'
import { usePanelStore } from '@/stores/panel'
import StoreShell from '@/components/store/StoreShell.vue'
import StoreState from '@/components/store/StoreState.vue'
import PublicationForm from '@/components/store/PublicationForm.vue'
import ReviewCycle from '@/components/panel/ReviewCycle.vue'
const store = useStore()
const panel = usePanelStore()
const route = useRoute()
const bundle = computed(() => store.developerDetail.data)
function load() {
  panel.clearAction()
  return store.loadDeveloperDetail(String(route.params.id))
}
watch(() => route.params.id, load, { immediate: true })
</script>
<template>
  <StoreShell
    :title="bundle ? `Editar ${bundle.application.name}` : 'Editar aplicación'"
    subtitle="Corrige lo necesario y vuelve a enviarla a revisión."
    ><RouterLink class="store-back" :to="`/developer/applications/${route.params.id}`"
      >← Volver a la aplicación</RouterLink
    ><StoreState
      :loading="store.developerDetail.loading"
      :error="store.developerDetail.error"
      @retry="load"
    /><template v-if="bundle && !store.developerDetail.loading"
      ><section class="store-section">
        <div class="store-section-heading"><h2>Ciclo de revisión</h2></div>
        <ReviewCycle :application="bundle.application" />
      </section>
      <PublicationForm
        v-if="bundle.editable"
        :key="bundle.application.id"
        :categories="bundle.categories"
        mode="edit"
        :application="bundle.application"
      />
      <p v-else class="store-alert" role="alert">
        Solo puedes editar aplicaciones en revisión, rechazadas o despublicadas.
      </p></template
    ></StoreShell
  >
</template>
