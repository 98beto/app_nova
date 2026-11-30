<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { useStore } from '@/stores/store'
import { useAuthStore } from '@/stores/auth'
import StoreShell from '@/components/store/StoreShell.vue'
import StoreState from '@/components/store/StoreState.vue'
import PublicationForm from '@/components/store/PublicationForm.vue'
import ActivationBanner from '@/components/panel/ActivationBanner.vue'

const store = useStore()
const auth = useAuthStore()
const activated = computed(() => !!auth.user?.developer_profile?.is_activated)
onMounted(() => {
  store.clearAction()
  void store.loadCategories()
})
</script>

<template>
  <StoreShell
    title="Nueva aplicación"
    subtitle="Completa todos los campos antes de enviar a revisión."
  >
    <ActivationBanner v-if="!activated" />
    <StoreState
      :loading="store.categories.loading"
      :error="store.categories.error"
      @retry="store.loadCategories"
    />
    <PublicationForm
      v-if="store.categories.data && !store.categories.loading"
      :categories="store.categories.data.categories"
      :disabled="!activated"
    />
  </StoreShell>
</template>
