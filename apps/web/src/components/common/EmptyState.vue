<script setup lang="ts">
import type { Component } from 'vue'
import { Film } from 'lucide-vue-next'

withDefaults(
  defineProps<{
    title: string
    description?: string
    icon?: Component
  }>(),
  {
    description: undefined,
    icon: undefined,
  },
)
</script>

<template>
  <div
    class="flex flex-col items-center justify-center rounded-lg border border-dashed border-border bg-surface/50 px-6 py-12 text-center"
  >
    <div
      class="mb-3 flex h-11 w-11 items-center justify-center rounded-lg border border-border bg-surface-elevated text-muted-foreground"
      aria-hidden="true"
    >
      <component :is="icon || Film" class="h-5 w-5" />
    </div>
    <h3 class="text-sm font-semibold text-foreground">{{ title }}</h3>
    <p v-if="description" class="mt-1 max-w-md text-sm text-muted-foreground">
      {{ description }}
    </p>
    <div v-if="$slots.actions" class="mt-4 flex flex-wrap items-center justify-center gap-2">
      <slot name="actions" />
    </div>
  </div>
</template>
