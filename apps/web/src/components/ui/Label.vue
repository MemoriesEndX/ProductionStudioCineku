<script setup lang="ts">
import { cn } from '@/utils/cn'

const props = defineProps<{
  forId?: string
  required?: boolean
  class?: string
}>()
</script>

<template>
  <label
    :for="forId"
    :class="
      cn(
        'block text-sm font-medium leading-none text-foreground peer-disabled:cursor-not-allowed peer-disabled:opacity-70',
        props.class,
      )
    "
  >
    <slot />
    <span v-if="required" class="ml-0.5 text-destructive" aria-hidden="true">*</span>
  </label>
</template>
