<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { usePanelStore } from '@/stores/panel'
import { dateLabel, money, priceLabel, statusLabels } from '@/lib/store'
import StoreShell from '@/components/store/StoreShell.vue'
import StoreState from '@/components/store/StoreState.vue'
import StorePagination from '@/components/store/StorePagination.vue'
import AppIcon from '@/components/store/AppIcon.vue'
import StoreIcon from '@/components/store/StoreIcon.vue'
import type { AdminModerationBundle, StoreApplication } from '@/types/store'
const tabs: { status: StoreApplication['status']; label: string }[] = [
  { status: 'pending_review', label: 'Pendientes' },
  { status: 'approved', label: 'Publicadas' },
  { status: 'rejected', label: 'Rechazadas' },
  { status: 'unpublished', label: 'Despublicadas' },
]
const route = useRoute()
const router = useRouter()
const panel = usePanelStore()
const bundle = computed(() => panel.adminModeration.data)
const search = ref(String(route.query.search ?? ''))
const number = (value: number) => value.toLocaleString('es')
const count = (counts: AdminModerationBundle['counts'], status: string) =>
  number((counts as Record<string, number>)[status] ?? 0)
function load() {
  return panel.loadAdminModeration({
    status: route.query.status ? String(route.query.status) : undefined,
    search: route.query.search ? String(route.query.search) : undefined,
    page: route.query.page ? String(route.query.page) : undefined,
  })
}
watch(() => [route.query.status, route.query.search, route.query.page], load, {
  immediate: true,
})
function visit(query: Record<string, string | undefined>) {
  void router.push({
    query: {
      status: bundle.value?.filters.status,
      search: search.value || undefined,
      ...query,
    },
  })
}
</script>
<template>
  <StoreShell
    title="Revisión de aplicaciones"
    :subtitle="
      bundle ? `${number(bundle.counts.pending_review)} envíos pendientes de decisión` : undefined
    "
    ><StoreState
      :loading="panel.adminModeration.loading"
      :error="panel.adminModeration.error"
      @retry="load" /><template v-if="bundle && !panel.adminModeration.loading"
      ><section class="store-stats store-stats-three">
        <article class="store-panel store-count-card">
          <strong>{{ number(bundle.counts.pending_review) }}</strong>
          <span class="store-badge store-status-pending_review">PENDIENTES</span>
        </article>
        <article class="store-panel store-count-card">
          <strong>{{ number(bundle.counts.approved) }}</strong>
          <span class="store-badge">PUBLICADAS</span>
        </article>
        <article class="store-panel store-count-card">
          <strong>{{ number(bundle.counts.approved_today) }}</strong>
          <span class="store-badge store-status-approved">APROBADAS HOY</span>
        </article>
      </section>
      <form class="store-search" role="search" @submit.prevent="visit({ page: undefined })">
        <StoreIcon name="search" /><input
          v-model="search"
          aria-label="Buscar por nombre o empresa"
          placeholder="Buscar por nombre o empresa"
        />
      </form>
      <div class="store-chips" role="tablist">
        <button
          v-for="tab in tabs"
          :key="tab.status"
          type="button"
          role="tab"
          :aria-selected="bundle.filters.status === tab.status"
          class="store-chip"
          :class="{ 'store-chip-active': bundle.filters.status === tab.status }"
          @click="visit({ status: tab.status, page: undefined })"
        >
          {{ tab.label }} · {{ count(bundle.counts, tab.status) }}
        </button>
      </div>
      <section class="store-section">
        <div class="store-section-heading">
          <h2>{{ statusLabels[bundle.filters.status] }}</h2>
          <RouterLink to="/admin/applications/create" class="store-button"
            ><StoreIcon name="plus" />Agregar aplicación</RouterLink
          >
        </div>
        <StoreState
          :empty="!bundle.applications.data.length"
          message="No hay aplicaciones en este estado."
        />
        <div class="store-own-app-list">
          <RouterLink
            v-for="app in bundle.applications.data"
            :key="app.id"
            :to="`/admin/applications/${app.id}`"
            class="store-own-app store-panel"
            ><AppIcon :url="app.icon_url" :name="app.name" :id="app.id" />
            <div class="store-own-app-name">
              <h3>{{ app.name }}</h3>
              <p>
                {{ app.developer.company_name }} · {{ app.category.name }} · {{ priceLabel(app) }}
              </p>
            </div>
            <span class="store-badge" :class="`store-status-${app.status}`">{{
              statusLabels[app.status]
            }}</span
            ><span class="store-own-app-stat"
              ><strong>{{
                dateLabel(
                  bundle.filters.status === 'pending_review' ? app.submitted_at : app.reviewed_at,
                )
              }}</strong
              ><small>{{
                bundle.filters.status === 'pending_review' ? 'enviada' : 'revisada'
              }}</small></span
            ><span class="store-own-app-stat"
              ><strong>{{ app.is_free ? number(app.downloads_count) : money(app.price) }}</strong
              ><small>{{ app.is_free ? 'descargas' : 'precio' }}</small></span
            ><StoreIcon name="arrow"
          /></RouterLink>
        </div>
        <StorePagination
          :meta="bundle.applications.meta"
          @change="(value) => visit({ page: String(value) })"
        />
      </section> </template
  ></StoreShell>
</template>
