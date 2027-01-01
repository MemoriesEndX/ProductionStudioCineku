<script setup lang="ts">
import Badge from '@/components/ui/Badge.vue'

defineProps<{
  name: string
  owner?: boolean
}>()
</script>

<template>
  <Badge :variant="owner ? 'primary' : 'default'">
    {{ name }}
  </Badge>
</template>
