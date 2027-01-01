<script setup lang="ts">
import { cn } from '@/utils/cn'

const model = defineModel<string | number>()

const props = withDefaults(
  defineProps<{
    id?: string
    name?: string
    required?: boolean
    disabled?: boolean
    error?: boolean
    class?: string
  }>(),
  {
    id: undefined,
    name: undefined,
    required: false,
    disabled: false,
    error: false,
    class: undefined,
  },
)
</script>

<template>
  <select
    :id="id"
    v-model="model"
    :name="name"
    :required="required"
    :disabled="disabled"
    :aria-invalid="error || undefined"
    :class="
      cn(
        'flex h-9 w-full rounded-md border bg-input px-3 py-1.5 text-sm text-foreground shadow-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50',
        error ? 'border-destructive focus-visible:ring-destructive' : 'border-border',
        props.class,
      )
    "
  >
    <slot />
  </select>
</template>
