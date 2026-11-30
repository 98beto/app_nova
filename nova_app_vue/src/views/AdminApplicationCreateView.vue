<script setup lang="ts">
import { onMounted } from 'vue'
import { useStore } from '@/stores/store'
import { usePanelStore } from '@/stores/panel'
import StoreShell from '@/components/store/StoreShell.vue'
import StoreState from '@/components/store/StoreState.vue'
import PublicationForm from '@/components/store/PublicationForm.vue'
const store = useStore()
const panel = usePanelStore()
onMounted(() => {
  panel.clearAction()
  void store.loadCategories()
})
</script>
<template>
  <StoreShell
    title="Agregar aplicación"
    subtitle="Publica una aplicación oficial con su icono, cuatro imágenes y precio."
    ><RouterLink to="/admin/applications" class="store-back">← Volver a aplicaciones</RouterLink
    ><StoreState
      :loading="store.categories.loading"
      :error="store.categories.error"
      @retry="store.loadCategories" /><PublicationForm
      v-if="store.categories.data && !store.categories.loading"
      :categories="store.categories.data.categories"
      mode="admin"
  /></StoreShell>
</template>
