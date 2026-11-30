<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { usePanelStore } from '@/stores/panel'
import StoreShell from '@/components/store/StoreShell.vue'
import StoreState from '@/components/store/StoreState.vue'
import StorePagination from '@/components/store/StorePagination.vue'
import StoreIcon from '@/components/store/StoreIcon.vue'
import type { AdminUser, AdminUsersBundle } from '@/types/store'
const filterLabels: Record<AdminUsersBundle['filters']['filter'], string> = {
  all: 'Todos',
  active: 'Activos',
  suspended: 'Suspendidos',
  developers: 'Desarrolladores',
}
const filters = Object.keys(filterLabels) as AdminUsersBundle['filters']['filter'][]
const statusLabels: Record<AdminUser['status'], string> = {
  active: 'ACTIVO',
  suspended: 'SUSPENDIDO',
  disabled: 'DESHABILITADO',
}
const route = useRoute()
const router = useRouter()
const panel = usePanelStore()
const bundle = computed(() => panel.adminUsers.data)
const search = ref(String(route.query.search ?? ''))
const busy = ref<number | null>(null)
const number = (value: number) => value.toLocaleString('es')
function load() {
  return panel.loadAdminUsers({
    filter: route.query.filter ? String(route.query.filter) : undefined,
    search: route.query.search ? String(route.query.search) : undefined,
    page: route.query.page ? String(route.query.page) : undefined,
  })
}
watch(() => [route.query.filter, route.query.search, route.query.page], load, {
  immediate: true,
})
function visit(query: Record<string, string | undefined>) {
  void router.push({
    query: { filter: bundle.value?.filters.filter, search: search.value || undefined, ...query },
  })
}
async function toggle(user: AdminUser) {
  busy.value = user.id
  await panel.setUserStatus(user, user.status === 'active' ? 'suspended' : 'active')
  busy.value = null
  await load()
}
</script>
<template>
  <StoreShell title="Usuarios de AppNova" subtitle="Administración de cuentas y permisos"
    ><form class="store-search" role="search" @submit.prevent="visit({ page: undefined })">
      <StoreIcon name="search" /><input
        v-model="search"
        aria-label="Buscar por nombre, correo o ID"
        placeholder="Buscar por nombre, correo o ID"
      />
    </form>
    <StoreState
      :loading="panel.adminUsers.loading"
      :error="panel.adminUsers.error"
      @retry="load" /><template v-if="bundle && !panel.adminUsers.loading"
      ><div class="store-chips" role="tablist">
        <button
          v-for="filter in filters"
          :key="filter"
          type="button"
          role="tab"
          :aria-selected="bundle.filters.filter === filter"
          class="store-chip"
          :class="{ 'store-chip-active': bundle.filters.filter === filter }"
          @click="visit({ filter, page: undefined })"
        >
          {{ filterLabels[filter] }} · {{ number(bundle.counts[filter]) }}
        </button>
      </div>
      <p v-if="panel.actionError" class="store-alert" role="alert">{{ panel.actionError }}</p>
      <section class="store-section">
        <div class="store-section-heading">
          <h2>{{ number(bundle.users.meta.total) }} cuentas</h2>
        </div>
        <StoreState
          :empty="!bundle.users.data.length"
          message="No hay cuentas con estos filtros."
        />
        <ol v-if="bundle.users.data.length" class="store-ranking">
          <li v-for="user in bundle.users.data" :key="user.id" class="store-panel">
            <div class="store-user-row">
              <span class="store-avatar"
                ><img v-if="user.avatar_url" :src="user.avatar_url" alt="" /><template v-else>{{
                  user.name.slice(0, 1)
                }}</template></span
              >
              <span class="store-ranking-name">
                <strong>{{ user.developer_profile?.company_name ?? user.name }}</strong>
                <small
                  >{{ user.email }} · ID {{ user.id }} ·
                  {{ number(user.downloads_count) }} descargas</small
                >
              </span>
              <span class="store-user-role">{{
                user.role === 'developer'
                  ? `Desarrollador${user.developer_profile?.payment_status === 'paid' ? '' : ' · sin activar'}`
                  : 'Usuario'
              }}</span>
              <span class="store-badge" :class="`store-status-${user.status}`">{{
                statusLabels[user.status]
              }}</span>
              <button
                type="button"
                class="store-button store-button-secondary"
                :disabled="busy === user.id"
                @click="toggle(user)"
              >
                {{ user.status === 'active' ? 'Suspender' : 'Reactivar' }}
              </button>
            </div>
          </li>
        </ol>
        <StorePagination
          :meta="bundle.users.meta"
          @change="(value) => visit({ page: String(value) })"
        />
      </section> </template
  ></StoreShell>
</template>
