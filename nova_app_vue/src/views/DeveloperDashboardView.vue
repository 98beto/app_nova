<script setup lang="ts">
import { computed, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useStore } from '@/stores/store'
import { money, monthLabel, priceLabel, statusLabels } from '@/lib/store'
import StoreShell from '@/components/store/StoreShell.vue'
import StoreState from '@/components/store/StoreState.vue'
import StorePagination from '@/components/store/StorePagination.vue'
import AppIcon from '@/components/store/AppIcon.vue'
import StoreIcon from '@/components/store/StoreIcon.vue'
import StatCard from '@/components/panel/StatCard.vue'
import BarChart from '@/components/panel/BarChart.vue'
import ActivationBanner from '@/components/panel/ActivationBanner.vue'
const route = useRoute()
const router = useRouter()
const store = useStore()
const bundle = computed(() => store.developer.data)
const currentMonth = computed(() => {
  const months = bundle.value?.monthly_revenue ?? []
  return months[months.length - 1]
})
const rate = computed(() => Math.round((bundle.value?.summary.commission_rate ?? 0.03) * 100))
const number = (value: number) => value.toLocaleString('es')
function load() {
  return store.loadDeveloper(String(route.query.page || '1'))
}
watch(
  () => [route.path, route.query.page],
  () => {
    store.clearAction()
    void load()
  },
  { immediate: true },
)
function page(value: number) {
  void router.push({ query: { ...route.query, page: String(value) } })
}
</script>
<template>
  <StoreShell
    :title="`Hola, ${bundle?.account.company_name || 'creador'}`"
    subtitle="Rendimiento consolidado de tus aplicaciones en AppNova."
    ><StoreState
      :loading="store.developer.loading"
      :error="store.developer.error"
      @retry="load" /><template v-if="bundle && !store.developer.loading"
      ><ActivationBanner v-if="!bundle.account.is_activated" />
      <section class="store-stats" aria-label="Resumen de tus aplicaciones">
        <StatCard
          icon="grid"
          :value="number(bundle.summary.applications_count)"
          label="Aplicaciones"
          :trend="`${number(bundle.summary.published_count)} publicadas`"
        />
        <StatCard
          icon="download"
          tone="store-violet"
          :value="number(bundle.summary.downloads_count)"
          label="Descargas"
          :trend="`${number(bundle.summary.sales_count)} ventas`"
        />
        <StatCard
          icon="dollar"
          tone="store-green"
          :value="money(bundle.summary.gross_revenue)"
          label="Ingresos brutos"
        />
        <StatCard
          icon="card"
          tone="store-amber"
          :value="money(bundle.summary.net_revenue)"
          label="Ganancias netas"
          :trend="`−${rate}% comisión`"
        />
      </section>
      <div class="store-two-col">
        <section class="store-panel">
          <div class="store-panel-heading">
            <h2>Ingresos mensuales</h2>
            <span>Últimos 6 meses</span>
          </div>
          <BarChart
            label="Ingresos brutos de los últimos seis meses"
            :bars="
              bundle.monthly_revenue.map((row) => ({
                label: monthLabel(row.month),
                value: Number(row.gross),
                title: `${monthLabel(row.month)}: ${money(row.gross)} brutos · ${money(row.net)} netos`,
              }))
            "
          />
        </section>
        <section v-if="currentMonth" class="store-dark-card">
          <h2>Liquidación de {{ monthLabel(currentMonth.month) }}</h2>
          <dl>
            <div>
              <dt>Ventas brutas</dt>
              <dd>{{ money(currentMonth.gross) }}</dd>
            </div>
            <div>
              <dt>Comisión AppNova · {{ rate }}%</dt>
              <dd>−{{ money(Number(currentMonth.gross) - Number(currentMonth.net)) }}</dd>
            </div>
            <div>
              <dt>Ganancias netas</dt>
              <dd class="store-net">{{ money(currentMonth.net) }}</dd>
            </div>
          </dl>
          <p>
            Total histórico: {{ money(bundle.summary.gross_revenue) }} brutos ·
            {{ money(bundle.summary.commission) }} de comisión.
          </p>
        </section>
      </div>
      <section class="store-developer-apps">
        <div class="store-section-heading">
          <h2>Tus aplicaciones</h2>
          <RouterLink
            v-if="bundle.account.is_activated"
            to="/developer/applications/create"
            class="store-button"
            ><StoreIcon name="plus" />Publicar app</RouterLink
          >
        </div>
        <StoreState
          :empty="!bundle.applications.data.length"
          message="Tu primera gran idea empieza aquí"
          ><RouterLink to="/developer/applications/create" class="store-link"
            >Publica tu primera aplicación →</RouterLink
          ></StoreState
        >
        <div class="store-own-app-list">
          <RouterLink
            v-for="app in bundle.applications.data"
            :key="app.id"
            :to="`/developer/applications/${app.id}`"
            class="store-own-app store-panel"
            ><AppIcon :url="app.icon_url" :name="app.name" :id="app.id" />
            <div class="store-own-app-name">
              <h3>{{ app.name }}</h3>
              <p>{{ app.category.name }} · {{ priceLabel(app) }}</p>
            </div>
            <span class="store-badge" :class="`store-status-${app.status}`">{{
              statusLabels[app.status]
            }}</span
            ><span class="store-own-app-stat"
              ><strong>{{ number(app.downloads_count) }}</strong
              ><small>descargas</small></span
            ><span class="store-own-app-stat"
              ><strong>{{ money(app.gross_revenue ?? '0') }}</strong
              ><small>ingresos</small></span
            ><StoreIcon name="arrow"
          /></RouterLink>
        </div>
        <StorePagination :meta="bundle.applications.meta" @change="page" />
      </section> </template
  ></StoreShell>
</template>
