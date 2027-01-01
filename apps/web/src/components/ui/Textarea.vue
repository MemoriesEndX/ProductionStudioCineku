<script setup lang="ts">
import { cn } from '@/utils/cn'

const model = defineModel<string>()

const props = withDefaults(
  defineProps<{
    id?: string
    name?: string
    placeholder?: string
    rows?: number
    required?: boolean
    disabled?: boolean
    maxlength?: number | string
    error?: boolean
    class?: string
  }>(),
  {
    id: undefined,
    name: undefined,
    placeholder: undefined,
    rows: 3,
    required: false,
    disabled: false,
    maxlength: undefined,
    error: false,
    class: undefined,
  },
)
</script>

<template>
  <textarea
    :id="id"
    v-model="model"
    :name="name"
    :rows="rows"
    :placeholder="placeholder"
    :required="required"
    :disabled="disabled"
    :maxlength="maxlength"
    :aria-invalid="error || undefined"
    :class="
      cn(
        'flex min-h-[84px] w-full rounded-md border bg-input px-3 py-2 text-sm text-foreground shadow-sm transition-colors placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50',
        error ? 'border-destructive focus-visible:ring-destructive' : 'border-border',
        props.class,
      )
    "
  />
</template>
