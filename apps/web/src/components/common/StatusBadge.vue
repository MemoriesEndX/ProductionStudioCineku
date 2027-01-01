<script setup lang="ts">
import { computed } from 'vue'
import Badge from '@/components/ui/Badge.vue'

const props = defineProps<{
  status: string
  label?: string
}>()

const variant = computed(() => {
  const normalized = props.status.toLowerCase()
  if (['active', 'connected', 'accepted', 'verified'].includes(normalized)) return 'success'
  if (['pending', 'checking', 'degraded'].includes(normalized)) return 'warning'
  if (['suspended', 'revoked', 'expired', 'deleted', 'offline'].includes(normalized))
    return 'destructive'
  return 'default'
})
</script>

<template>
  <Badge :variant="variant">
    <span class="h-1.5 w-1.5 rounded-full bg-current" aria-hidden="true" />
    <span>{{ label || status }}</span>
  </Badge>
</template>
