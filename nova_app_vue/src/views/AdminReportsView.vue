<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { usePanelStore } from '@/stores/panel'
import StoreShell from '@/components/store/StoreShell.vue'
import StoreState from '@/components/store/StoreState.vue'
import StoreIcon from '@/components/store/StoreIcon.vue'
import type { ReportKey } from '@/types/store'

const reportFiles: Record<ReportKey, string> = {
  finanzas: 'Finanzas',
  descargas: 'Descargas',
  usuarios: 'Usuarios',
  moderacion: 'Moderacion',
  promociones: 'Promociones',
}
const reportIcons: Record<ReportKey, string> = {
  finanzas: 'dollar',
  descargas: 'download',
  usuarios: 'users',
  moderacion: 'shield',
  promociones: 'spark',
}
const panel = usePanelStore()
const bundle = computed(() => panel.adminReports.data)
const from = ref('')
const to = ref('')
const downloading = ref<ReportKey | null>(null)
const downloaded = ref('')
onMounted(() => void panel.loadAdminReports())
watch(
  bundle,
  (value) => {
    if (value && !from.value) {
      from.value = value.range.from
      to.value = value.range.to
    }
  },
  { immediate: true },
)
/** Client-side check that mirrors the server rules for the report period. */
const problem = computed(() => {
  if (!bundle.value) return ''
  if (!from.value || !to.value) return 'Indica las dos fechas del periodo.'
  if (from.value > to.value) return 'La fecha de fin debe ser igual o posterior al inicio.'
  if (to.value > bundle.value.range.to) return 'La fecha de fin no puede ser futura.'
  const days =
    (new Date(`${to.value}T00:00:00Z`).getTime() - new Date(`${from.value}T00:00:00Z`).getTime()) /
    86400000
  return days > 366 ? 'El periodo no puede superar un año.' : ''
})
const filename = (key: ReportKey) => `AppNova_${reportFiles[key]}_${from.value}_${to.value}.xlsx`
async function download(key: ReportKey) {
  downloading.value = key
  downloaded.value = ''
  const name = await panel.downloadReport(key, from.value, to.value, filename(key))
  downloading.value = null
  if (name) downloaded.value = `Se descargó ${name}.`
}
</script>
<template>
  <StoreShell
    title="Centro de reportes"
    subtitle="Datos listos para análisis y auditoría, exportables a Excel"
    ><StoreState
      :loading="panel.adminReports.loading"
      :error="panel.adminReports.error"
      @retry="panel.loadAdminReports"
    /><template v-if="bundle && !panel.adminReports.loading"
      ><div class="store-report-toolbar">
        <label class="store-field"
          >Desde<input v-model="from" type="date" :max="bundle.range.to"
        /></label>
        <label class="store-field"
          >Hasta<input v-model="to" type="date" :max="bundle.range.to"
        /></label>
      </div>
      <p v-if="problem" class="store-alert" role="alert">{{ problem }}</p>
      <p v-else-if="panel.actionError" class="store-alert" role="alert">
        {{ panel.actionError }}
      </p>
      <p v-if="downloaded" class="store-success" role="status">{{ downloaded }}</p>
      <section class="store-section">
        <div class="store-section-heading"><h2>Reportes disponibles</h2></div>
        <ol class="store-ranking">
          <li v-for="report in bundle.reports" :key="report.key" class="store-panel">
            <div class="store-report-row">
              <span class="store-stat-icon store-green"
                ><StoreIcon :name="reportIcons[report.key]"
              /></span>
              <span class="store-ranking-name"
                ><strong>{{ report.title }}</strong
                ><small>{{ report.description }}</small></span
              >
              <span class="store-report-file">{{ filename(report.key) }}</span>
              <button
                type="button"
                class="store-button store-button-success"
                :disabled="!!problem || downloading !== null"
                @click="download(report.key)"
              >
                <StoreIcon name="download" />{{
                  downloading === report.key ? 'Generando…' : 'Exportar a Excel'
                }}
              </button>
            </div>
          </li>
        </ol>
      </section></template
    ></StoreShell
  >
</template>
