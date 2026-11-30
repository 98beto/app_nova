<script setup lang="ts">
import StoreIcon from '@/components/store/StoreIcon.vue'
</script>
<template>
  <section class="store-publication-status store-panel" role="status">
    <div>
      <p class="store-eyebrow">ACTIVACIÓN PENDIENTE</p>
      <h2>Activa tu cuenta de desarrollador</h2>
      <p class="store-muted">
        Realiza el pago único con PayPal Sandbox para poder enviar aplicaciones. Mientras tanto
        puedes descargar y reseñar.
      </p>
    </div>
    <RouterLink to="/developer/account" class="store-button"
      ><StoreIcon name="shield" />Activar cuenta</RouterLink
    >
  </section>
</template>
