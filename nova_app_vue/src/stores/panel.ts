import { defineStore } from 'pinia'
import { reactive, ref, watch } from 'vue'
import { apiDownload, apiRequest, ApiError, initializeCsrf } from '@/lib/api'
import { useAuthStore } from '@/stores/auth'
import router from '@/router'
import type {
  AdminAnalyticsBundle,
  AdminApplicationBundle,
  AdminDashboardBundle,
  AdminModerationBundle,
  AdminPromotion,
  AdminPromotionsBundle,
  AdminReportsBundle,
  AdminUser,
  AdminUsersBundle,
  DeveloperAccountBundle,
  DeveloperApplicationBundle,
  ModerationInput,
  PaymentOrderBundle,
  PromotionInput,
  PublicationInput,
  PurchasesBundle,
  ResubmissionInput,
} from '@/types/store'

type Resource<T> = { data: T | null; loading: boolean; error: string; sequence: number }
function resource<T>(): Resource<T> {
  return { data: null, loading: false, error: '', sequence: 0 }
}

/** Payments, purchases and administrator panel state. */
export const usePanelStore = defineStore('panel', () => {
  const auth = useAuthStore()
  const developerAccount = reactive(resource<DeveloperAccountBundle>())
  const purchases = reactive(resource<PurchasesBundle>())
  const adminDashboard = reactive(resource<AdminDashboardBundle>())
  const adminAnalytics = reactive(resource<AdminAnalyticsBundle>())
  const adminModeration = reactive(resource<AdminModerationBundle>())
  const adminApplication = reactive(resource<AdminApplicationBundle>())
  const adminUsers = reactive(resource<AdminUsersBundle>())
  const adminPromotions = reactive(resource<AdminPromotionsBundle>())
  const adminReports = reactive(resource<AdminReportsBundle>())
  const saving = ref(false)
  const actionError = ref('')
  const fieldErrors = ref<Record<string, string[]>>({})
  const sessionVersion = ref(0)
  const states = [
    developerAccount,
    purchases,
    adminDashboard,
    adminAnalytics,
    adminModeration,
    adminApplication,
    adminUsers,
    adminPromotions,
    adminReports,
  ]

  function reset() {
    sessionVersion.value++
    for (const state of states) {
      state.sequence++
      state.data = null
      state.loading = false
      state.error = ''
    }
    clearAction()
  }
  watch(() => auth.user?.id, reset, { flush: 'sync' })

  function clearAction() {
    actionError.value = ''
    fieldErrors.value = {}
  }
  function message(error: unknown): string {
    if (error instanceof ApiError) {
      if (error.status === 401) {
        auth.user = null
        void router.push({
          path: '/login',
          query: { redirect: router.currentRoute.value.fullPath },
        })
        return 'Tu sesión expiró. Inicia sesión para continuar.'
      }
      const first = Object.values(error.errors ?? {})[0]?.[0]
      return first ?? error.message
    }
    return 'No se pudo conectar con AppNova. Inténtalo de nuevo.'
  }
  async function load<T>(state: Resource<T>, path: string, keepData = false) {
    const sequence = ++state.sequence
    state.loading = !keepData || state.data === null
    state.error = ''
    if (state.loading) state.data = null
    try {
      const result = await apiRequest<T>(path)
      if (state.sequence === sequence) state.data = result
    } catch (error) {
      if (state.sequence === sequence) state.error = message(error)
    } finally {
      if (state.sequence === sequence) state.loading = false
    }
  }
  function apply<T>(state: Resource<T>, data: T) {
    state.sequence++
    state.data = data
    state.loading = false
    state.error = ''
  }
  async function mutate<T>(action: () => Promise<T>): Promise<T | null> {
    if (saving.value) return null
    const session = sessionVersion.value
    saving.value = true
    clearAction()
    try {
      await initializeCsrf()
      const result = await action()
      return session === sessionVersion.value ? result : null
    } catch (error) {
      if (session === sessionVersion.value) {
        actionError.value = message(error)
        fieldErrors.value = error instanceof ApiError ? error.errors : {}
      }
      return null
    } finally {
      saving.value = false
    }
  }
  function json(method: string, value: unknown): RequestInit {
    return {
      method,
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(value),
    }
  }
  function applicationForm(input: PublicationInput | ResubmissionInput, method?: string) {
    const form = new FormData()
    if (method) form.append('_method', method)
    for (const key of ['name', 'description', 'category_id', 'minimum_age', 'price'] as const)
      form.append(key, String(input[key]))
    if (input.icon) form.append('icon', input.icon)
    input.screenshots?.forEach((file) => form.append('screenshots[]', file))
    return form
  }
  function query(values: Record<string, string | undefined>) {
    const params = new URLSearchParams()
    Object.entries(values).forEach(([key, value]) => value && params.set(key, value))
    const text = params.toString()
    return text ? `?${text}` : ''
  }

  /** Used by the PayPal buttons: the server decides the amount and returns the order ID. */
  async function startOrder(path: string): Promise<PaymentOrderBundle> {
    await initializeCsrf()
    return apiRequest<PaymentOrderBundle>(path, { method: 'POST' })
  }
  async function capture<T>(paymentId: number): Promise<T> {
    await initializeCsrf()
    return apiRequest<T>(`/api/v1/payments/${paymentId}/capture`, { method: 'POST' })
  }

  return {
    developerAccount,
    purchases,
    adminDashboard,
    adminAnalytics,
    adminModeration,
    adminApplication,
    adminUsers,
    adminPromotions,
    adminReports,
    saving,
    actionError,
    fieldErrors,
    message,
    clearAction,
    reset,
    startOrder,
    capture,
    applyDeveloperAccount: (data: DeveloperAccountBundle) => apply(developerAccount, data),
    loadDeveloperAccount: () => load(developerAccount, '/api/v1/developer/account'),
    loadPurchases: (page = '1') =>
      load(purchases, `/api/v1/purchases?purchases_page=${encodeURIComponent(page)}`),
    loadAdminDashboard: () => load(adminDashboard, '/api/v1/admin/dashboard'),
    loadAdminAnalytics: () => load(adminAnalytics, '/api/v1/admin/analytics'),
    loadAdminModeration: (filters: Record<string, string | undefined>) =>
      load(adminModeration, `/api/v1/admin/applications${query(filters)}`, true),
    loadAdminApplication: (id: string) =>
      load(adminApplication, `/api/v1/admin/applications/${encodeURIComponent(id)}`),
    loadAdminUsers: (filters: Record<string, string | undefined>) =>
      load(adminUsers, `/api/v1/admin/users${query(filters)}`, true),
    loadAdminPromotions: (page?: string) =>
      load(adminPromotions, `/api/v1/admin/promotions${query({ page })}`, true),
    loadAdminReports: () => load(adminReports, '/api/v1/admin/reports'),
    async createPromotion(input: PromotionInput) {
      const result = await mutate(() =>
        apiRequest<AdminPromotionsBundle & { promotion: AdminPromotion }>(
          '/api/v1/admin/promotions',
          json('POST', {
            ...input,
            starts_at: new Date(input.starts_at).toISOString(),
            ends_at: new Date(input.ends_at).toISOString(),
          }),
        ),
      )
      if (result) {
        const { promotion: _created, ...bundle } = result
        apply(adminPromotions, bundle)
      }
      return result
    },
    async togglePromotion(promotion: AdminPromotion) {
      const result = await mutate(() =>
        apiRequest<{ promotion: AdminPromotion }>(
          `/api/v1/admin/promotions/${promotion.id}`,
          json('PATCH', { is_active: !promotion.is_active }),
        ),
      )
      if (result && adminPromotions.data) {
        adminPromotions.data.promotions.data = adminPromotions.data.promotions.data.map((row) =>
          row.id === promotion.id ? result.promotion : row,
        )
      }
      return result
    },
    /** Downloads the Excel workbook with the session cookie and saves it with the server's file name. */
    downloadReport: (key: string, from: string, to: string, filename: string) =>
      mutate(() =>
        apiDownload(
          `/api/v1/admin/reports/${encodeURIComponent(key)}${query({ from, to })}`,
          filename,
        ),
      ),
    async moderate(id: number, input: ModerationInput) {
      const result = await mutate(() =>
        apiRequest<AdminApplicationBundle>(
          `/api/v1/admin/applications/${id}/status`,
          json('PUT', input),
        ),
      )
      if (result) apply(adminApplication, result)
      return result
    },
    async setUserStatus(user: AdminUser, status: 'active' | 'suspended') {
      const result = await mutate(() =>
        apiRequest<{ user: AdminUser }>(
          `/api/v1/admin/users/${user.id}`,
          json('PATCH', { status }),
        ),
      )
      if (result && adminUsers.data) {
        adminUsers.data.users.data = adminUsers.data.users.data.map((row) =>
          row.id === user.id
            ? { ...row, ...result.user, downloads_count: row.downloads_count }
            : row,
        )
      }
      return result
    },
    adminPublish: (input: PublicationInput) =>
      mutate(() =>
        apiRequest<AdminApplicationBundle>('/api/v1/admin/applications', {
          method: 'POST',
          body: applicationForm(input),
        }),
      ),
    resubmit: (id: number, input: ResubmissionInput) =>
      mutate(() =>
        apiRequest<DeveloperApplicationBundle>(`/api/v1/developer/applications/${id}`, {
          method: 'POST',
          body: applicationForm(input, 'PUT'),
        }),
      ),
  }
})
