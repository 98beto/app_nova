<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import type { Category, PublicationInput, StoreApplication } from '@/types/store'
import { useStore } from '@/stores/store'
import { usePanelStore } from '@/stores/panel'
import { useRouteOperation } from '@/composables/useRouteOperation'
import ImagePicker from './ImagePicker.vue'
import StoreIcon from './StoreIcon.vue'
type Mode = 'developer' | 'admin' | 'edit'
const props = withDefaults(
  defineProps<{
    categories: Category[]
    mode?: Mode
    application?: StoreApplication
    disabled?: boolean
  }>(),
  { mode: 'developer', application: undefined, disabled: false },
)
const copy: Record<
  Mode,
  { title: string; subtitle: string; notice: string; submit: string; busy: string }
> = {
  developer: {
    title: 'Nueva aplicación',
    subtitle: 'Completa todos los campos antes de enviar.',
    notice:
      'Tu aplicación quedará en revisión. Un administrador la aprobará antes de publicarla en la tienda.',
    submit: 'Enviar a revisión',
    busy: 'Enviando…',
  },
  admin: {
    title: 'Nueva aplicación oficial',
    subtitle: 'Se publica con el perfil AppNova Oficial.',
    notice: 'Como administrador, la aplicación se publicará de inmediato en la tienda.',
    submit: 'Publicar aplicación',
    busy: 'Publicando…',
  },
  edit: {
    title: 'Editar y reenviar',
    subtitle: 'Corrige los detalles indicados y vuelve a enviarla.',
    notice:
      'Al guardar, la aplicación vuelve a revisión. Deja las imágenes vacías para conservar las actuales.',
    submit: 'Guardar y reenviar',
    busy: 'Guardando…',
  },
}
const store = useStore()
const panel = usePanelStore()
const router = useRouter()
const captureOperation = useRouteOperation()
const editing = computed(() => props.mode === 'edit' && !!props.application)
const text = computed(() => copy[props.mode])
const saving = computed(() => (props.mode === 'developer' ? store.saving : panel.saving))
const actionError = computed(() =>
  props.mode === 'developer' ? store.actionError : panel.actionError,
)
const fieldErrors = computed(() =>
  props.mode === 'developer' ? store.fieldErrors : panel.fieldErrors,
)
const existingScreens = computed(() =>
  [...(props.application?.screenshots ?? [])].sort((a, b) => a.position - b.position),
)
const form = reactive({
  name: props.application?.name ?? '',
  description: props.application?.description ?? '',
  category_id: props.application ? String(props.application.category.id) : '',
  minimum_age: props.application?.minimum_age ?? 0,
  price: props.application?.price ?? '0.00',
})
const icon = ref<File | null>(null)
const screenshots = ref<(File | null)[]>([null, null, null, null])
const validation = ref('')
async function submit() {
  validation.value = ''
  const picked = screenshots.value.filter(Boolean).length
  const base = {
    ...form,
    category_id: Number(form.category_id),
    minimum_age: Number(form.minimum_age),
  }
  if (editing.value && props.application) {
    if (picked > 0 && picked < 4) {
      validation.value =
        'Selecciona las cuatro capturas nuevas o deja todas vacías para conservar las actuales.'
      return
    }
    const result = await panel.resubmit(props.application.id, {
      ...base,
      icon: icon.value,
      screenshots: picked === 4 ? (screenshots.value as PublicationInput['screenshots']) : null,
    })
    if (result) await router.push(`/developer/applications/${result.application.id}?resubmitted=1`)
    return
  }
  if (!icon.value || picked !== 4) {
    validation.value = 'Añade un icono y exactamente cuatro capturas de pantalla.'
    return
  }
  const input = {
    ...base,
    icon: icon.value,
    screenshots: [...screenshots.value] as PublicationInput['screenshots'],
  }
  if (props.mode === 'admin') {
    const result = await panel.adminPublish(input)
    if (result) await router.push(`/admin/applications/${result.application.id}`)
    return
  }
  const isCurrent = captureOperation()
  const session = store.sessionVersion
  const result = await store.publish(input)
  if (!result || session !== store.sessionVersion) return
  if (isCurrent()) await router.push(`/developer/applications/${result.application.id}?published=1`)
  else store.publicationNotice = { id: result.application.id, name: result.application.name }
}
</script>
<template>
  <section id="publish" class="store-publication">
    <div class="store-section-heading">
      <div>
        <p class="store-eyebrow">COMPARTE TU PRÓXIMA GRAN IDEA</p>
        <h2>{{ text.title }}</h2>
        <p class="store-muted">{{ text.subtitle }}</p>
      </div>
    </div>
    <form @submit.prevent="submit">
      <fieldset :disabled="disabled || saving">
        <div class="store-publish-grid">
          <div class="store-panel">
            <h3>Información principal</h3>
            <label class="store-field"
              >Nombre de la aplicación<input
                v-model="form.name"
                required
                maxlength="255"
                placeholder="El nombre de tu próxima gran idea" /></label
            ><label class="store-field"
              >Descripción<textarea
                v-model="form.description"
                required
                maxlength="20000"
                rows="6"
                placeholder="Cuéntanos qué hace especial a tu app…"
              />
            </label>
            <div class="store-field-grid store-field-grid-three">
              <label class="store-field"
                >Categoría<select v-model="form.category_id" required>
                  <option disabled value="">Seleccionar</option>
                  <option v-for="category in categories" :key="category.id" :value="category.id">
                    {{ category.name }}
                  </option>
                </select></label
              ><label class="store-field"
                >Edad mínima<input
                  v-model="form.minimum_age"
                  required
                  type="number"
                  min="0"
                  max="18"
                  step="1" /></label
              ><label class="store-field"
                >Precio (USD)<input
                  v-model="form.price"
                  required
                  type="number"
                  min="0"
                  max="9999999999.99"
                  step="0.01"
              /></label>
            </div>
            <p class="store-muted store-small">
              Indica 0 para una aplicación gratuita. Las apps de pago se compran con PayPal Sandbox
              y AppNova retiene un 3% de comisión.
            </p>
          </div>
          <div class="store-panel">
            <h3>Recursos visuales</h3>
            <p class="store-muted store-small">JPG, PNG o WebP · máximo 5 MB por imagen.</p>
            <ImagePicker
              v-model="icon"
              label="Icono de la aplicación"
              :existing="application?.icon_url"
              :error="fieldErrors.icon?.[0]"
            />
            <h4>Cuatro capturas de pantalla</h4>
            <div class="store-upload-grid">
              <ImagePicker
                v-for="(_, index) in screenshots"
                :key="index"
                v-model="screenshots[index]"
                :label="`Captura ${index + 1}`"
                :existing="existingScreens[index]?.url"
                :error="fieldErrors[`screenshots.${index}`]?.[0]"
              />
            </div>
          </div>
        </div>
        <div class="store-publish-notice">
          <StoreIcon name="check" />
          <p>{{ text.notice }}</p>
        </div>
        <p v-if="validation || actionError" class="store-alert" role="alert">
          {{ validation || actionError }}
        </p>
        <ul v-if="Object.keys(fieldErrors).length" class="store-alert">
          <li v-for="(messages, field) in fieldErrors" :key="field">
            {{ field }}: {{ messages[0] }}
          </li>
        </ul>
        <div class="store-form-actions">
          <span class="store-muted store-small"
            >Revisa los datos antes de compartir tu aplicación.</span
          ><button class="store-button" :disabled="saving || disabled || !categories.length">
            <StoreIcon :name="mode === 'admin' ? 'plus' : 'send'" />{{
              saving ? text.busy : text.submit
            }}
          </button>
        </div>
      </fieldset>
    </form>
  </section>
</template>
