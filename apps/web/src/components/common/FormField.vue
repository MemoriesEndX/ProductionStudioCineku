<script setup lang="ts">
import Label from '@/components/ui/Label.vue'

defineProps<{
  label: string
  forId?: string
  required?: boolean
  hint?: string
  error?: string
}>()
</script>

<template>
  <div class="space-y-1.5">
    <Label :for-id="forId" :required="required">{{ label }}</Label>
    <slot />
    <p v-if="error" role="alert" class="text-xs font-medium text-destructive">
      {{ error }}
    </p>
    <p v-else-if="hint" class="text-xs text-muted-foreground">
      {{ hint }}
    </p>
  </div>
</template>
