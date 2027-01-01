<script setup lang="ts">
import { cn } from '@/utils/cn'

const model = defineModel<string | number>()

const props = withDefaults(
  defineProps<{
    id?: string
    name?: string
    type?: string
    placeholder?: string
    autocomplete?: string
    required?: boolean
    disabled?: boolean
    readonly?: boolean
    maxlength?: number | string
    minlength?: number | string
    error?: boolean
    class?: string
  }>(),
  {
    id: undefined,
    name: undefined,
    type: 'text',
    placeholder: undefined,
    autocomplete: undefined,
    required: false,
    disabled: false,
    readonly: false,
    maxlength: undefined,
    minlength: undefined,
    error: false,
    class: undefined,
  },
)
</script>

<template>
  <input
    :id="id"
    v-model="model"
    :name="name"
    :type="type"
    :placeholder="placeholder"
    :autocomplete="autocomplete"
    :required="required"
    :disabled="disabled"
    :readonly="readonly"
    :maxlength="maxlength"
    :minlength="minlength"
    :aria-invalid="error || undefined"
    :class="
      cn(
        'flex h-9 w-full rounded-md border bg-input px-3 py-1.5 text-sm text-foreground shadow-sm transition-colors placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50',
        error ? 'border-destructive focus-visible:ring-destructive' : 'border-border',
        props.class,
      )
    "
  />
</template>
