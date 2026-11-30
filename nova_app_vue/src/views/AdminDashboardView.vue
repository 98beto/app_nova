<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { usePanelStore } from '@/stores/panel'
import { dateLabel, money, weekdayLabel } from '@/lib/store'
import StoreShell from '@/components/store/StoreShell.vue'
import StoreState from '@/components/store/StoreState.vue'
import StatCard from '@/components/panel/StatCard.vue'
import BarChart from '@/components/panel/BarChart.vue'
import DonutChart from '@/components/panel/DonutChart.vue'
import AppRanking from '@/components/panel/AppRanking.vue'
const panel = usePanelStore()
const bundle = computed(() => panel.adminDashboard.data)
const number = (value: number) => value.toLocaleString('es')
const today = dateLabel(new Date().toISOString())
onMounted(() => void panel.loadAdminDashboard())
</script>
<template>
  <StoreShell title="Panel de administración" :subtitle="`Vista global de AppNova · ${today}`"
    ><StoreState
      :loading="panel.adminDashboard.loading"
      :error="panel.adminDashboard.error"
      @retry="panel.loadAdminDashboard" /><template v-if="bundle && !panel.adminDashboard.loading"
      ><section class="store-stats" aria-label="Indicadores clave">
        <StatCard
          icon="users"
          :value="number(bundle.kpis.active_users)"
          label="Usuarios activos"
          :trend="`${number(bundle.kpis.developers)} devs`"
        />
        <StatCard
          icon="grid"
          tone="store-violet"
          :value="number(bundle.kpis.applications)"
          label="Aplicaciones"
          :trend="`${number(bundle.kpis.pending_reviews)} en revisión`"
        />
        <StatCard
          icon="download"
          tone="store-green"
          :value="number(bundle.kpis.downloads)"
          label="Descargas"
          :trend="`+${number(bundle.kpis.downloads_this_week)} semana`"
        />
        <StatCard
          icon="dollar"
          tone="store-amber"
          :value="money(bundle.kpis.revenue)"
          label="Ingresos"
          :trend="`${money(bundle.kpis.store_income)} tienda`"
        />
      </section>
      <div class="store-two-col">
        <section class="store-panel">
          <div class="store-panel-heading">
            <h2>Descargas semanales</h2>
            <span>Últimos 7 días</span>
          </div>
          <BarChart
            label="Descargas de los últimos siete días"
            :bars="
              bundle.weekly_downloads.map((day) => ({
                label: weekdayLabel(day.date),
                value: day.total,
                title: `${dateLabel(`${day.date}T12:00:00`)}: ${number(day.total)} descargas`,
              }))
            "
          />
        </section>
        <section class="store-panel">
          <div class="store-panel-heading">
            <h2>Audiencia</h2>
            <RouterLink to="/admin/analytics" class="store-link">Ver analítica</RouterLink>
          </div>
          <div class="store-donuts">
            <DonutChart :value="bundle.audience.female_share" label="Mujeres" />
            <DonutChart
              :value="bundle.audience.young_adult_share"
              label="18–34 años"
              color="#8a5cf6"
            />
          </div>
          <p class="store-muted store-small">
            Porcentaje sobre {{ number(bundle.audience.downloads) }} descargas totales.
          </p>
        </section>
      </div>
      <section class="store-section">
        <div class="store-section-heading">
          <h2>Aplicaciones más descargadas</h2>
          <RouterLink to="/admin/analytics" class="store-link">Ver ranking completo</RouterLink>
        </div>
        <AppRanking
          :applications="bundle.top_downloaded"
          :to="(app) => `/admin/applications/${app.id}`"
          :value="(app) => `${number(app.downloads_count)} descargas`"
        />
      </section> </template
  ></StoreShell>
</template>
