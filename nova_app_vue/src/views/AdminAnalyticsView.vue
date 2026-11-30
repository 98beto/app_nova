<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { usePanelStore } from '@/stores/panel'
import { money } from '@/lib/store'
import StoreShell from '@/components/store/StoreShell.vue'
import StoreState from '@/components/store/StoreState.vue'
import AppIcon from '@/components/store/AppIcon.vue'
import AppRanking from '@/components/panel/AppRanking.vue'
import type { StoreApplication } from '@/types/store'
const panel = usePanelStore()
const bundle = computed(() => panel.adminAnalytics.data)
const number = (value: number) => value.toLocaleString('es')
const to = (app: StoreApplication) => `/admin/applications/${app.id}`
const segmentGroups = computed(() =>
  bundle.value
    ? [
        { title: 'Más descargadas por género', segments: bundle.value.by_gender },
        { title: 'Más descargadas por rango de edad', segments: bundle.value.by_age },
      ]
    : [],
)
onMounted(() => void panel.loadAdminAnalytics())
</script>
<template>
  <StoreShell title="Analítica" subtitle="Descargas, recaudación, tendencias y audiencia."
    ><StoreState
      :loading="panel.adminAnalytics.loading"
      :error="panel.adminAnalytics.error"
      @retry="panel.loadAdminAnalytics"
    /><template v-if="bundle && !panel.adminAnalytics.loading"
      ><div class="store-two-col">
        <section class="store-section">
          <div class="store-section-heading"><h2>Más descargadas</h2></div>
          <AppRanking
            :applications="bundle.top_downloaded"
            :to="to"
            :value="(app) => `${number(app.downloads_count)} descargas`"
          />
        </section>
        <section class="store-section">
          <div class="store-section-heading"><h2>Mayor recaudación</h2></div>
          <AppRanking
            :applications="bundle.top_revenue"
            :to="to"
            :value="(app) => money(app.gross_revenue ?? '0')"
            empty="Aún no hay ventas de aplicaciones de pago."
          />
        </section>
      </div>
      <section class="store-section">
        <div class="store-section-heading"><h2>En tendencia · últimos 7 días</h2></div>
        <AppRanking
          :applications="bundle.trending"
          :to="to"
          :value="(app) => `+${number(app.trending_downloads_count)} esta semana`"
          empty="No hubo descargas en los últimos 7 días."
        />
      </section>
      <section v-for="group in segmentGroups" :key="group.title" class="store-section">
        <div class="store-section-heading">
          <h2>{{ group.title }}</h2>
        </div>
        <div class="store-segments">
          <article
            v-for="segment in group.segments"
            :key="segment.key"
            class="store-panel store-segment"
          >
            <h3>{{ segment.label }}</h3>
            <p>{{ number(segment.downloads) }} descargas</p>
            <ol v-if="segment.applications.length" class="store-ranking">
              <li v-for="(row, index) in segment.applications" :key="row.application.id">
                <RouterLink :to="to(row.application)">
                  <span class="store-rank">{{ index + 1 }}</span>
                  <AppIcon
                    :url="row.application.icon_url"
                    :name="row.application.name"
                    :id="row.application.id"
                  />
                  <span class="store-ranking-name">
                    <strong>{{ row.application.name }}</strong>
                    <small>{{ row.application.category.name }}</small>
                  </span>
                  <span class="store-ranking-value">{{ number(row.downloads) }}</span>
                </RouterLink>
              </li>
            </ol>
            <p v-else class="store-muted store-small">Sin descargas en este segmento.</p>
          </article>
        </div>
      </section>
    </template></StoreShell
  >
</template>
