<script setup lang="ts">
import { Loader2 } from 'lucide-vue-next'
import { cn } from '@/utils/cn'

const props = withDefaults(
  defineProps<{
    size?: 'sm' | 'md' | 'lg'
    class?: string
  }>(),
  {
    size: 'md',
    class: undefined,
  },
)
</script>

<template>
  <Loader2
    aria-hidden="true"
    :class="
      cn(
        'animate-spin text-primary',
        size === 'sm' && 'h-4 w-4',
        size === 'md' && 'h-5 w-5',
        size === 'lg' && 'h-7 w-7',
        props.class,
      )
    "
  />
</template>
