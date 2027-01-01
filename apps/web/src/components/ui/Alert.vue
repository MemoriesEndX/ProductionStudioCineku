<script setup lang="ts">
import { computed } from 'vue'
import { AlertCircle, CheckCircle2, Info, AlertTriangle } from 'lucide-vue-next'
import { cn } from '@/utils/cn'

const props = withDefaults(
  defineProps<{
    variant?: 'default' | 'info' | 'success' | 'warning' | 'destructive'
    title?: string
    class?: string
  }>(),
  {
    variant: 'default',
    title: undefined,
    class: undefined,
  },
)

const role = computed(() =>
  props.variant === 'destructive' || props.variant === 'warning' ? 'alert' : 'status',
)

const iconComponent = computed(() => {
  if (props.variant === 'success') return CheckCircle2
  if (props.variant === 'warning') return AlertTriangle
  if (props.variant === 'destructive') return AlertCircle
  return Info
})
</script>

<template>
  <div
    :role="role"
    :class="
      cn(
        'flex gap-3 rounded-lg border p-3.5 text-sm',
        variant === 'default' && 'border-border bg-surface text-foreground',
        variant === 'info' && 'border-info/30 bg-info-subtle text-foreground',
        variant === 'success' && 'border-success/30 bg-success-subtle text-foreground',
        variant === 'warning' && 'border-warning/30 bg-warning-subtle text-foreground',
        variant === 'destructive' && 'border-destructive/30 bg-destructive-subtle text-foreground',
        props.class,
      )
    "
  >
    <component
      :is="iconComponent"
      class="mt-0.5 h-4 w-4 shrink-0"
      :class="{
        'text-muted-foreground': variant === 'default',
        'text-info': variant === 'info',
        'text-success': variant === 'success',
        'text-warning': variant === 'warning',
        'text-destructive': variant === 'destructive',
      }"
      aria-hidden="true"
    />
    <div class="min-w-0 flex-1 space-y-1">
      <p v-if="title" class="font-medium leading-tight">{{ title }}</p>
      <div class="text-sm leading-relaxed"><slot /></div>
    </div>
  </div>
</template>
