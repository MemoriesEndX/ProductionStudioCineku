<script setup lang="ts">
import { cn } from '@/utils/cn'

const props = withDefaults(
  defineProps<{
    size?: 'narrow' | 'default' | 'wide'
    class?: string
  }>(),
  {
    size: 'default',
    class: undefined,
  },
)
</script>

<template>
  <div
    :class="
      cn(
        'mx-auto w-full px-4 py-6 sm:px-6 lg:px-8',
        size === 'narrow' && 'max-w-2xl',
        size === 'default' && 'max-w-5xl',
        size === 'wide' && 'max-w-7xl',
        props.class,
      )
    "
  >
    <slot />
  </div>
</template>
