<script setup lang="ts">
import { computed, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { usePanelStore } from '@/stores/panel'
import { dateLabel, money, paymentStatusLabels } from '@/lib/store'
import StoreShell from '@/components/store/StoreShell.vue'
import StoreState from '@/components/store/StoreState.vue'
import StorePagination from '@/components/store/StorePagination.vue'
import StoreIcon from '@/components/store/StoreIcon.vue'
import StatCard from '@/components/panel/StatCard.vue'
const route = useRoute()
const router = useRouter()
const panel = usePanelStore()
const bundle = computed(() => panel.purchases.data)
function load() {
  return panel.loadPurchases(String(route.query.purchases_page || '1'))
}
watch(() => route.query.purchases_page, load, { immediate: true })
function page(value: number) {
  void router.push({ query: { ...route.query, purchases_page: String(value) } })
}
</script>
<template>
  <StoreShell title="Compras" subtitle="Historial de pagos realizados con PayPal Sandbox."
    ><StoreState
      :loading="panel.purchases.loading"
      :error="panel.purchases.error"
      @retry="load" /><template v-if="bundle && !panel.purchases.loading"
      ><section class="store-stats">
        <StatCard
          icon="dollar"
          tone="store-green"
          :value="money(bundle.summary.total_spent)"
          label="Dinero gastado"
        />
        <StatCard
          icon="card"
          :value="bundle.summary.purchases_count.toLocaleString('es')"
          label="Apps compradas"
        />
        <StatCard
          icon="download"
          tone="store-violet"
          :value="bundle.summary.free_downloads_count.toLocaleString('es')"
          label="Descargas gratuitas"
        />
        <StatCard
          icon="spark"
          tone="store-amber"
          :value="money(bundle.summary.total_saved)"
          label="Ahorrado con promociones"
        />
      </section>
      <section class="store-section">
        <div class="store-section-heading">
          <h2>Historial de pagos</h2>
          <RouterLink to="/store" class="store-link">Descubrir más →</RouterLink>
        </div>
        <StoreState :empty="!bundle.payments.data.length" message="Aún no has realizado compras."
          ><RouterLink to="/store" class="store-link">Explora el catálogo →</RouterLink></StoreState
        >
        <ol v-if="bundle.payments.data.length" class="store-ranking">
          <li v-for="payment in bundle.payments.data" :key="payment.id" class="store-panel">
            <div>
              <span class="store-stat-icon"
                ><StoreIcon :name="payment.purpose === 'developer_activation' ? 'shield' : 'card'"
              /></span>
              <span class="store-ranking-name">
                <strong
                  ><RouterLink
                    v-if="payment.application"
                    :to="`/store/${payment.application.id}`"
                    >{{ payment.application.name }}</RouterLink
                  ><template v-else>Activación de desarrollador</template></strong
                >
                <small
                  >{{ payment.purpose === 'developer_activation' ? 'Pago único' : 'Compra' }} ·
                  {{ money(payment.amount) }} {{ payment.currency }} ·
                  {{
                    payment.promotion
                      ? `Promoción «${payment.promotion.name}» −${money(payment.discount_amount)} ·`
                      : ''
                  }}
                  {{ dateLabel(payment.paid_at ?? payment.created_at) }}</small
                >
              </span>
              <span class="store-badge" :class="`store-status-${payment.status}`">{{
                paymentStatusLabels[payment.status]
              }}</span>
            </div>
          </li>
        </ol>
        <StorePagination :meta="bundle.payments.meta" label="Páginas de compras" @change="page" />
      </section> </template
  ></StoreShell>
</template>
