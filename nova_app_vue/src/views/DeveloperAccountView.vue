<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { usePanelStore } from '@/stores/panel'
import { useAuthStore } from '@/stores/auth'
import { dateLabel, money, paymentStatusLabels } from '@/lib/store'
import type { CheckoutState } from '@/lib/paypal'
import type { DeveloperAccountBundle } from '@/types/store'
import StoreShell from '@/components/store/StoreShell.vue'
import StoreState from '@/components/store/StoreState.vue'
import StoreIcon from '@/components/store/StoreIcon.vue'
import PayPalCheckout from '@/components/panel/PayPalCheckout.vue'
const panel = usePanelStore()
const auth = useAuthStore()
const bundle = computed(() => panel.developerAccount.data)
const checkout = ref<CheckoutState>('idle')
onMounted(async () => {
  await panel.loadDeveloperAccount()
  const account = panel.developerAccount.data?.account
  checkout.value = account?.is_activated
    ? 'success'
    : account?.payment_status === 'failed'
      ? 'error'
      : 'idle'
})
function captured(result: unknown) {
  const data = result as DeveloperAccountBundle
  panel.applyDeveloperAccount(data)
  checkout.value = 'success'
  if (auth.user?.developer_profile) {
    auth.user.developer_profile.payment_status = 'paid'
    auth.user.developer_profile.activated_at = data.account.activated_at
    auth.user.developer_profile.is_activated = true
  }
}
const states = computed(() => [
  {
    key: 'pending',
    badge: 'store-status-pending',
    label: 'PENDIENTE',
    text: 'Esperando confirmación de PayPal. No cierres esta ventana.',
    current: checkout.value === 'pending' || checkout.value === 'idle',
    tone: 'store-state-card-current',
  },
  {
    key: 'success',
    badge: 'store-status-completed',
    label: 'EXITOSO',
    text: 'Pago confirmado. Tu cuenta ya puede publicar aplicaciones.',
    current: checkout.value === 'success',
    tone: 'store-state-card-done',
  },
  {
    key: 'error',
    badge: 'store-status-denied',
    label: 'RECHAZADO',
    text: 'El método fue rechazado. Prueba otra cuenta Sandbox.',
    current: checkout.value === 'error',
    tone: 'store-state-card-error',
  },
])
</script>
<template>
  <StoreShell
    :title="
      bundle?.account.is_activated
        ? 'Tu cuenta de desarrollador'
        : 'Activa tu cuenta de desarrollador'
    "
    :subtitle="
      bundle?.account.is_activated
        ? `Activa desde el ${dateLabel(bundle.account.activated_at)}.`
        : 'Un último paso antes de publicar en AppNova.'
    "
    ><StoreState
      :loading="panel.developerAccount.loading"
      :error="panel.developerAccount.error"
      @retry="panel.loadDeveloperAccount"
    /><template v-if="bundle && !panel.developerAccount.loading">
      <div class="store-two-col">
        <section class="store-panel">
          <h2>Cuenta de desarrollador</h2>
          <dl class="store-definition">
            <div>
              <dt>Nombre de empresa</dt>
              <dd>{{ bundle.account.company_name ?? '—' }}</dd>
            </div>
            <div>
              <dt>Correo de contacto</dt>
              <dd>{{ bundle.account.email }}</dd>
            </div>
            <div>
              <dt>Estado</dt>
              <dd>{{ bundle.account.is_activated ? 'Activada' : 'Pendiente de pago' }}</dd>
            </div>
            <div>
              <dt>Activación</dt>
              <dd>{{ dateLabel(bundle.account.activated_at) }}</dd>
            </div>
          </dl>
          <p class="store-muted store-small">
            La cuenta requiere un pago único de registro. No existen cargos recurrentes.
          </p>
        </section>
        <section class="store-panel store-paypal-card">
          <header>
            <strong><StoreIcon name="card" /> PayPal Sandbox</strong>
            <span class="store-badge">PRUEBA</span>
          </header>
          <span class="store-muted store-small">Pago único de registro</span>
          <p class="store-paypal-amount">
            {{ money(bundle.fee.amount) }} {{ bundle.fee.currency }}
          </p>
          <p v-if="bundle.account.is_activated" class="store-success" role="status">
            <StoreIcon name="check" /> Pago confirmado. Ya puedes publicar aplicaciones.
          </p>
          <PayPalCheckout
            v-else
            :config="bundle.paypal"
            start-path="/api/v1/developer/activation"
            @state="(state) => (checkout = state)"
            @captured="captured"
          />
        </section>
      </div>
      <section class="store-section">
        <div class="store-section-heading">
          <h2>Estados del pago</h2>
          <span class="store-link store-small">PayPal Sandbox</span>
        </div>
        <div class="store-state-cards">
          <article
            v-for="state in states"
            :key="state.key"
            class="store-panel store-state-card"
            :class="{ [state.tone]: state.current }"
            :aria-current="state.current ? 'step' : undefined"
          >
            <span class="store-badge" :class="state.badge">{{ state.label }}</span>
            <span>{{ state.text }}</span>
          </article>
        </div>
      </section>
      <section v-if="bundle.payments.length" class="store-section">
        <div class="store-section-heading"><h2>Historial de pagos de activación</h2></div>
        <ol class="store-ranking">
          <li v-for="payment in bundle.payments" :key="payment.id" class="store-panel">
            <div>
              <span class="store-ranking-name">
                <strong>Activación · {{ money(payment.amount) }} {{ payment.currency }}</strong>
                <small
                  >{{ dateLabel(payment.paid_at ?? payment.created_at) }} · Orden
                  {{ payment.provider_order_id }}</small
                >
              </span>
              <span class="store-badge" :class="`store-status-${payment.status}`">{{
                paymentStatusLabels[payment.status]
              }}</span>
            </div>
          </li>
        </ol>
      </section>
    </template></StoreShell
  >
</template>
