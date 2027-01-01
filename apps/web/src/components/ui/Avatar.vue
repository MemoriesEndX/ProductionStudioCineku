<script setup lang="ts">
import { computed } from 'vue'
import { getInitials } from '@/utils/format'
import { cn } from '@/utils/cn'

const props = withDefaults(
  defineProps<{
    name?: string | null
    size?: 'sm' | 'md' | 'lg'
    class?: string
  }>(),
  {
    name: '',
    size: 'md',
    class: undefined,
  },
)

const initials = computed(() => getInitials(props.name))
</script>

<template>
  <span
    role="img"
    :aria-label="name || initials"
    :class="
      cn(
        'inline-flex shrink-0 items-center justify-center rounded-md border border-border bg-primary-subtle font-semibold text-primary-text select-none',
        size === 'sm' && 'h-7 w-7 text-xs',
        size === 'md' && 'h-8 w-8 text-xs',
        size === 'lg' && 'h-10 w-10 text-sm',
        props.class,
      )
    "
  >
    {{ initials }}
  </span>
</template>
