<script setup lang="ts">
import { cn } from '@/utils/cn'

const props = defineProps<{ class?: string }>()
</script>

<template>
  <div :class="cn('flex items-center gap-2 border-t border-border px-5 py-3.5', props.class)">
    <slot />
  </div>
</template>
