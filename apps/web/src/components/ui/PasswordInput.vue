<script setup lang="ts">
import { ref } from 'vue'
import { Eye, EyeOff } from 'lucide-vue-next'
import { useI18n } from 'vue-i18n'
import { cn } from '@/utils/cn'

const model = defineModel<string>()
const { t } = useI18n()
const visible = ref(false)

const props = withDefaults(
  defineProps<{
    id?: string
    name?: string
    placeholder?: string
    autocomplete?: string
    required?: boolean
    disabled?: boolean
    minlength?: number | string
    maxlength?: number | string
    error?: boolean
    class?: string
  }>(),
  {
    id: undefined,
    name: undefined,
    placeholder: undefined,
    autocomplete: undefined,
    required: false,
    disabled: false,
    minlength: undefined,
    maxlength: undefined,
    error: false,
    class: undefined,
  },
)
</script>

<template>
  <div class="relative flex w-full items-center">
    <input
      :id="id"
      v-model="model"
      :name="name"
      :type="visible ? 'text' : 'password'"
      :placeholder="placeholder"
      :autocomplete="autocomplete"
      :required="required"
      :disabled="disabled"
      :minlength="minlength"
      :maxlength="maxlength"
      :aria-invalid="error || undefined"
      :class="
        cn(
          'flex h-9 w-full rounded-md border bg-input py-1.5 pr-10 pl-3 text-sm text-foreground shadow-sm transition-colors placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50',
          error ? 'border-destructive focus-visible:ring-destructive' : 'border-border',
          props.class,
        )
      "
    />
    <button
      type="button"
      :disabled="disabled"
      :aria-label="visible ? t('a11y.hidePassword') : t('a11y.showPassword')"
      :aria-pressed="visible"
      class="absolute right-1.5 inline-flex h-7 w-7 items-center justify-center rounded text-muted-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
      @click="visible = !visible"
    >
      <EyeOff v-if="visible" class="h-4 w-4" aria-hidden="true" />
      <Eye v-else class="h-4 w-4" aria-hidden="true" />
    </button>
  </div>
</template>
