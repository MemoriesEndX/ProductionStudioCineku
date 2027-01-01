<script setup lang="ts">
import Skeleton from '@/components/ui/Skeleton.vue'
import Spinner from '@/components/ui/Spinner.vue'

withDefaults(
  defineProps<{
    mode?: 'spinner' | 'skeleton'
    label?: string
    rows?: number
  }>(),
  {
    mode: 'skeleton',
    label: undefined,
    rows: 3,
  },
)
</script>

<template>
  <div role="status" aria-live="polite" class="space-y-3">
    <div v-if="mode === 'spinner'" class="flex items-center gap-2.5 py-6 text-sm text-muted-foreground">
      <Spinner size="sm" />
      <span>{{ label || 'Memuat…' }}</span>
    </div>
    <template v-else>
      <Skeleton v-for="idx in rows" :key="idx" class="h-12 w-full" />
      <span class="sr-only">{{ label || 'Memuat…' }}</span>
    </template>
  </div>
</template>
