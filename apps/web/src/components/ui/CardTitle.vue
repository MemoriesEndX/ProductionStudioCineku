<script setup lang="ts">
import { cn } from '@/utils/cn'

const props = defineProps<{ class?: string }>()
</script>

<template>
  <h3 :class="cn('text-base font-semibold leading-tight tracking-tight text-foreground', props.class)">
    <slot />
  </h3>
</template>
