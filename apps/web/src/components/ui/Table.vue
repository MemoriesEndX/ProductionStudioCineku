<script setup lang="ts">
import { cn } from '@/utils/cn'

const props = defineProps<{ class?: string }>()
</script>

<template>
  <div :class="cn('w-full overflow-x-auto rounded-lg border border-border bg-surface', props.class)">
    <table class="w-full caption-bottom text-left text-sm">
      <slot />
    </table>
  </div>
</template>
