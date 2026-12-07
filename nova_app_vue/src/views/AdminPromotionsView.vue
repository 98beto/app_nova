<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { usePanelStore } from '@/stores/panel'
import { apiRequest } from '@/lib/api'
import { dateLabel, money } from '@/lib/store'
import StoreShell from '@/components/store/StoreShell.vue'
import StoreState from '@/components/store/StoreState.vue'
import StorePagination from '@/components/store/StorePagination.vue'
import StoreIcon from '@/components/store/StoreIcon.vue'
import StatCard from '@/components/panel/StatCard.vue'
import type { AdminPromotion, AdminUsersBundle, PromotionInput } from '@/types/store'

type PickedUser = { id: number; name: string; email: string }
const statusLabels: Record<AdminPromotion['status'], string> = {
  running: 'VIGENTE',
  scheduled: 'PROGRAMADA',
  expired: 'FINALIZADA',
  inactive: 'DESACTIVADA',
}
const audiences = [
  {
    value: 'random',
    title: 'Aleatoria',
    description: 'Elige al azar un porcentaje de los usuarios activos.',
    icon: 'spark',
  },
  {
    value: 'segment',
    title: 'Dirigida',
    description: 'Segmenta por género, edad o categoría descargada.',
    icon: 'users',
  },
  {
    value: 'selected',
    title: 'Usuarios elegidos',
    description: 'Busca y elige a cada usuario.',
    icon: 'user',
  },
] as const
const route = useRoute()
const router = useRouter()
const panel = usePanelStore()
const bundle = computed(() => panel.adminPromotions.data)
const number = (value: number) => value.toLocaleString('es')
/** Value for <input type="datetime-local"> in the browser's time zone. */
const localDateTime = (value: Date) =>
  new Date(value.getTime() - value.getTimezoneOffset() * 60000).toISOString().slice(0, 16)
function blank(): PromotionInput {
  const now = new Date()
  return {
    name: '',
    message: '',
    discount_type: 'percentage',
    discount_value: '20',
    starts_at: localDateTime(now),
    ends_at: localDateTime(new Date(now.getTime() + 7 * 86400000)),
    max_redemptions: '',
    all_applications: true,
    application_ids: [],
    audience: 'random',
    percentage: '25',
    user_ids: [],
    gender: '',
    age_min: '',
    age_max: '',
    category_id: '',
  }
}
const form = reactive<PromotionInput>(blank())
const search = ref('')
const results = ref<PickedUser[]>([])
const picked = ref<PickedUser[]>([])
const searchError = ref('')
const busy = ref<number | null>(null)
const created = ref('')
const estimate = computed(() => {
  const eligible = bundle.value?.options.eligible_users ?? 0
  return Math.max(eligible ? 1 : 0, Math.round((eligible * Number(form.percentage)) / 100))
})
function load() {
  return panel.loadAdminPromotions(route.query.page ? String(route.query.page) : undefined)
}
watch(() => route.query.page, load, { immediate: true })
function audienceLabel(promotion: AdminPromotion) {
  const users = `${number(promotion.users_count)} usuarios`
  if (promotion.audience === 'random')
    return `Aleatoria · ${promotion.audience_rules?.percentage ?? 0}% · ${users}`
  return promotion.audience === 'selected' ? `Usuarios elegidos · ${users}` : `Segmento · ${users}`
}
function toggleApplication(id: number) {
  form.application_ids = form.application_ids.includes(id)
    ? form.application_ids.filter((item) => item !== id)
    : [...form.application_ids, id]
}
async function findUsers() {
  searchError.value = ''
  try {
    const params = new URLSearchParams({ search: search.value, filter: 'active' })
    const result = await apiRequest<AdminUsersBundle>(`/api/v1/admin/users?${params}`)
    results.value = result.users.data
      .filter((user) => !picked.value.some((item) => item.id === user.id))
      .map(({ id, name, email }) => ({ id, name, email }))
  } catch {
    searchError.value = 'No se pudo buscar usuarios. Inténtalo de nuevo.'
  }
}
function pick(user: PickedUser) {
  picked.value = [...picked.value, user]
  form.user_ids = picked.value.map((item) => item.id)
  results.value = results.value.filter((item) => item.id !== user.id)
}
function unpick(id: number) {
  picked.value = picked.value.filter((item) => item.id !== id)
  form.user_ids = picked.value.map((item) => item.id)
}
async function submit() {
  created.value = ''
  const result = await panel.createPromotion({ ...form })
  if (!result) return
  created.value = `Promoción «${result.promotion.name}» creada para ${number(result.promotion.users_count)} usuarios.`
  Object.assign(form, blank())
  picked.value = []
  results.value = []
  search.value = ''
  if (route.query.page) void router.push({ query: {} })
}
async function toggle(promotion: AdminPromotion) {
  busy.value = promotion.id
  await panel.togglePromotion(promotion)
  busy.value = null
}
</script>
<template>
  <StoreShell
    title="Promociones"
    subtitle="Descuentos para usuarios elegidos al azar o por segmento"
    ><StoreState
      :loading="panel.adminPromotions.loading"
      :error="panel.adminPromotions.error"
      @retry="load" /><template v-if="bundle && !panel.adminPromotions.loading"
      ><section class="store-stats" aria-label="Resumen de promociones">
        <StatCard
          icon="spark"
          :value="number(bundle.summary.running)"
          label="Promociones vigentes"
          :trend="`${number(bundle.summary.total)} en total`"
        />
        <StatCard
          icon="check"
          tone="store-green"
          :value="number(bundle.summary.redemptions)"
          label="Usos"
        />
        <StatCard
          icon="dollar"
          tone="store-amber"
          :value="money(bundle.summary.discount_total)"
          label="Descuento otorgado"
        />
        <StatCard
          icon="users"
          tone="store-violet"
          :value="number(bundle.options.eligible_users)"
          label="Usuarios elegibles"
        />
      </section>
      <form class="store-publication" @submit.prevent="submit">
        <fieldset :disabled="panel.saving">
          <div class="store-two-col">
            <section class="store-panel">
              <h2>Nueva promoción</h2>
              <label class="store-field"
                >Nombre<input
                  v-model="form.name"
                  required
                  maxlength="120"
                  placeholder="Semana Productiva"
                  :aria-invalid="!!panel.fieldErrors.name"
              /></label>
              <label class="store-field"
                >Mensaje<input
                  v-model="form.message"
                  maxlength="255"
                  placeholder="20% de descuento en apps seleccionadas"
              /></label>
              <div class="store-field-grid store-field-grid-three">
                <label class="store-field"
                  >Tipo de descuento<select v-model="form.discount_type">
                    <option value="percentage">Porcentaje</option>
                    <option value="fixed">Monto fijo (USD)</option>
                  </select></label
                >
                <label class="store-field"
                  >{{ form.discount_type === 'percentage' ? 'Descuento (%)' : 'Descuento (USD)'
                  }}<input
                    v-model="form.discount_value"
                    type="number"
                    required
                    min="0.01"
                    step="0.01"
                    :max="form.discount_type === 'percentage' ? '100' : '9999.99'"
                    :aria-invalid="!!panel.fieldErrors.discount_value"
                /></label>
                <label class="store-field"
                  >Límite de usos<input
                    v-model="form.max_redemptions"
                    type="number"
                    min="1"
                    step="1"
                    placeholder="Sin límite"
                /></label>
              </div>
              <div class="store-field-grid">
                <label class="store-field"
                  >Inicio<input v-model="form.starts_at" type="datetime-local" required
                /></label>
                <label class="store-field"
                  >Fin<input
                    v-model="form.ends_at"
                    type="datetime-local"
                    required
                    :aria-invalid="!!panel.fieldErrors.ends_at"
                /></label>
              </div>
              <label class="store-check"
                ><input v-model="form.all_applications" type="checkbox" />Aplicar a todas las apps
                de pago</label
              >
              <template v-if="!form.all_applications">
                <div
                  v-if="bundle.options.applications.length"
                  class="store-check-list"
                  role="group"
                  aria-label="Aplicaciones con descuento"
                >
                  <label
                    v-for="app in bundle.options.applications"
                    :key="app.id"
                    class="store-check"
                    ><input
                      type="checkbox"
                      :checked="form.application_ids.includes(app.id)"
                      @change="toggleApplication(app.id)"
                    />{{ app.name }}<small>{{ money(app.price) }}</small></label
                  >
                </div>
                <p v-else class="store-muted store-small">
                  Todavía no hay aplicaciones de pago publicadas.
                </p>
              </template>
            </section>
            <section class="store-panel">
              <h2>Audiencia</h2>
              <div class="store-audience-options">
                <button
                  v-for="option in audiences"
                  :key="option.value"
                  type="button"
                  class="store-audience-option"
                  :aria-pressed="form.audience === option.value"
                  @click="form.audience = option.value"
                >
                  <StoreIcon :name="option.icon" /><span
                    ><strong>{{ option.title }}</strong
                    ><small>{{ option.description }}</small></span
                  >
                </button>
              </div>
              <label v-if="form.audience === 'random'" class="store-field"
                >Porcentaje de usuarios<input
                  v-model="form.percentage"
                  type="number"
                  min="1"
                  max="100"
                  step="1"
                  required
                /><small class="store-muted"
                  >≈ {{ number(estimate) }} de
                  {{ number(bundle.options.eligible_users) }} usuarios</small
                ></label
              >
              <template v-if="form.audience === 'segment'">
                <div class="store-field-grid">
                  <label class="store-field"
                    >Género<select v-model="form.gender">
                      <option value="">Todos</option>
                      <option
                        v-for="gender in bundle.options.genders"
                        :key="gender.value"
                        :value="gender.value"
                      >
                        {{ gender.label }}
                      </option>
                    </select></label
                  >
                  <label class="store-field"
                    >Descargó apps de<select v-model="form.category_id">
                      <option value="">Cualquier categoría</option>
                      <option
                        v-for="category in bundle.options.categories"
                        :key="category.id"
                        :value="String(category.id)"
                      >
                        {{ category.name }}
                      </option>
                    </select></label
                  >
                </div>
                <div class="store-field-grid">
                  <label class="store-field"
                    >Edad mínima<input v-model="form.age_min" type="number" min="0" max="120"
                  /></label>
                  <label class="store-field"
                    >Edad máxima<input v-model="form.age_max" type="number" min="0" max="120"
                  /></label>
                </div>
              </template>
              <div v-if="form.audience === 'selected'">
                <label class="store-field"
                  >Buscar usuarios<span class="store-search"
                    ><StoreIcon name="search" /><input
                      v-model="search"
                      type="search"
                      placeholder="Nombre, correo o ID"
                      @keydown.enter.prevent="findUsers" /></span
                ></label>
                <button
                  type="button"
                  class="store-button store-button-secondary"
                  @click="findUsers"
                >
                  Buscar
                </button>
                <p v-if="searchError" class="store-alert" role="alert">{{ searchError }}</p>
                <ul v-if="results.length" class="store-user-results">
                  <li v-for="user in results" :key="user.id">
                    <button type="button" @click="pick(user)">
                      <strong>{{ user.name }}</strong> · {{ user.email }}
                    </button>
                  </li>
                </ul>
                <div class="store-picked" aria-label="Usuarios elegidos">
                  <button
                    v-for="user in picked"
                    :key="user.id"
                    type="button"
                    :aria-label="`Quitar a ${user.name}`"
                    @click="unpick(user.id)"
                  >
                    {{ user.name }}<StoreIcon name="close" />
                  </button>
                </div>
              </div>
              <ul v-if="Object.keys(panel.fieldErrors).length" class="store-alert" role="alert">
                <li v-for="(messages, field) in panel.fieldErrors" :key="field">
                  {{ messages[0] }}
                </li>
              </ul>
              <p v-else-if="panel.actionError" class="store-alert" role="alert">
                {{ panel.actionError }}
              </p>
              <p v-if="created" class="store-success" role="status">{{ created }}</p>
              <button class="store-button">
                <StoreIcon name="plus" />{{ panel.saving ? 'Creando…' : 'Crear promoción' }}
              </button>
            </section>
          </div>
        </fieldset>
      </form>
      <section class="store-section">
        <div class="store-section-heading">
          <h2>{{ number(bundle.promotions.meta.total) }} promociones</h2>
        </div>
        <StoreState
          :empty="!bundle.promotions.data.length"
          message="Todavía no hay promociones. Crea la primera arriba."
        />
        <ol v-if="bundle.promotions.data.length" class="store-ranking">
          <li v-for="promotion in bundle.promotions.data" :key="promotion.id" class="store-panel">
            <div class="store-promo-row">
              <span class="store-ranking-name">
                <strong>{{ promotion.name }} · {{ promotion.discount_label }}</strong>
                <small
                  >{{ promotion.code }} ·
                  {{
                    promotion.all_applications
                      ? 'Todas las apps de pago'
                      : promotion.applications.map((app) => app.name).join(', ')
                  }}</small
                >
                <p>
                  {{ audienceLabel(promotion) }} · {{ dateLabel(promotion.starts_at) }} –
                  {{ dateLabel(promotion.ends_at) }}
                </p>
              </span>
              <span class="store-promo-usage"
                ><strong
                  >{{ number(promotion.redemptions_count)
                  }}{{
                    promotion.max_redemptions ? ` / ${number(promotion.max_redemptions)}` : ''
                  }}
                  usos</strong
                >{{ money(promotion.discount_total) }} de descuento</span
              >
              <span class="store-badge" :class="`store-status-${promotion.status}`">{{
                statusLabels[promotion.status]
              }}</span>
              <button
                type="button"
                class="store-button store-button-secondary"
                :disabled="busy === promotion.id"
                @click="toggle(promotion)"
              >
                {{ promotion.is_active ? 'Desactivar' : 'Activar' }}
              </button>
            </div>
          </li>
        </ol>
        <StorePagination
          :meta="bundle.promotions.meta"
          @change="(value) => router.push({ query: { page: String(value) } })"
        />
      </section> </template
  ></StoreShell>
</template>
