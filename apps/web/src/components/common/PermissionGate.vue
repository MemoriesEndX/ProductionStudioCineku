<script setup lang="ts">
import { computed } from 'vue'
import { usePermissions } from '@/composables/usePermissions'

const props = defineProps<{
  permission?: string
  anyOf?: string[]
  allOf?: string[]
}>()

const { can, canAny, canAll } = usePermissions()

const allowed = computed(() => {
  if (props.permission && !can(props.permission)) return false
  if (props.anyOf?.length && !canAny(...props.anyOf)) return false
  if (props.allOf?.length && !canAll(...props.allOf)) return false
  return true
})
</script>

<template>
  <slot v-if="allowed" />
  <slot v-else name="fallback" />
</template>
