<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { usePanelStore } from '@/stores/panel'
import { loadPayPal } from '@/lib/paypal'
import type { CheckoutState, PayPalButtons } from '@/lib/paypal'
import type { PayPalConfig } from '@/types/store'

const props = defineProps<{ config: PayPalConfig; startPath: string }>()
const emit = defineEmits<{
  captured: [result: unknown]
  state: [state: CheckoutState, message: string]
}>()
const panel = usePanelStore()
const container = ref<HTMLDivElement | null>(null)
const message = ref('')
const loading = ref(props.config.configured)
let buttons: PayPalButtons | null = null
let active = true

function report(state: CheckoutState, text: string) {
  if (!active) return
  message.value = state === 'error' ? text : ''
  emit('state', state, text)
}

async function mountButtons() {
  if (!props.config.configured || !container.value) return
  let paymentId: number | null = null
  let lastError = ''
  try {
    const paypal = await loadPayPal(props.config)
    if (!active || !container.value) return
    buttons = paypal.Buttons({
      style: { layout: 'vertical', color: 'blue', shape: 'rect', label: 'pay' },
      createOrder: async () => {
        lastError = ''
        report('pending', '')
        try {
          const result = await panel.startOrder(props.startPath)
          paymentId = result.payment.id
          return result.payment.provider_order_id ?? ''
        } catch (error) {
          lastError = panel.message(error)
          throw error
        }
      },
      onApprove: async () => {
        if (paymentId === null) return
        try {
          const result = await panel.capture<unknown>(paymentId)
          report('success', '')
          emit('captured', result)
        } catch (error) {
          report('error', panel.message(error))
        }
      },
      onCancel: () => report('error', 'Cancelaste el pago en PayPal.'),
      onError: () =>
        report('error', lastError || 'PayPal no pudo procesar el pago. Inténtalo de nuevo.'),
    })
    await buttons.render(container.value)
  } catch (error) {
    report('error', error instanceof Error ? error.message : 'No se pudo cargar PayPal.')
  } finally {
    if (active) loading.value = false
  }
}

onMounted(() => void mountButtons())
watch(
  () => [props.config.client_id, props.config.currency, props.startPath],
  () => {
    void buttons?.close?.().catch(() => undefined)
    if (container.value) container.value.innerHTML = ''
    loading.value = props.config.configured
    void mountButtons()
  },
)
onBeforeUnmount(() => {
  active = false
  void buttons?.close?.().catch(() => undefined)
})
</script>
<template>
  <p v-if="!config.configured" class="store-alert" role="alert">
    PayPal Sandbox no está configurado en el servidor. Agrega PAYPAL_CLIENT_ID y
    PAYPAL_CLIENT_SECRET para habilitar pagos.
  </p>
  <div v-else>
    <p v-if="loading" class="store-muted store-small" role="status">Cargando PayPal Sandbox…</p>
    <div ref="container" class="store-paypal-buttons" />
    <p v-if="message" class="store-alert" role="alert">{{ message }}</p>
    <p class="store-muted store-small">
      Entorno seguro de simulación. No se realizará ningún cargo real.
    </p>
  </div>
</template>
