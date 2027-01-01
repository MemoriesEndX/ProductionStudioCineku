<script setup lang="ts">
import { Primitive } from 'reka-ui'
import { cn } from '@/utils/cn'
defineProps<{ class?: string }>()
</script>

<template>
  <Primitive as="button" type="button" :class="cn('inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border px-4 text-sm font-semibold hover:bg-neutral-500/15 disabled:opacity-60', $props.class)">
    <slot />
  </Primitive>
</template>
