<script setup lang="ts">
import { cn } from '@/utils/cn'

const props = defineProps<{ class?: string }>()
</script>

<template>
  <div
    aria-hidden="true"
    :class="cn('animate-pulse rounded-md bg-surface-elevated', props.class)"
  />
</template>
