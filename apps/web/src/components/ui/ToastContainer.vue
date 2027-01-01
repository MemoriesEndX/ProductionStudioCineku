<script setup lang="ts">
import { X, CheckCircle2, AlertCircle, AlertTriangle, Info } from 'lucide-vue-next'
import { useI18n } from 'vue-i18n'
import { useToast } from '@/composables/useToast'

const { toasts, dismiss } = useToast()
const { t } = useI18n()
</script>

<template>
  <div
    aria-live="polite"
    aria-atomic="false"
    class="pointer-events-none fixed right-4 bottom-4 z-[60] flex w-full max-w-sm flex-col gap-2"
  >
    <div
      v-for="item in toasts"
      :key="item.id"
      role="status"
      class="pointer-events-auto flex items-start gap-3 rounded-lg border border-border bg-surface-elevated p-3.5 text-sm text-foreground shadow-lg"
    >
      <CheckCircle2
        v-if="item.variant === 'success'"
        class="mt-0.5 h-4 w-4 shrink-0 text-success"
        aria-hidden="true"
      />
      <AlertCircle
        v-else-if="item.variant === 'destructive'"
        class="mt-0.5 h-4 w-4 shrink-0 text-destructive"
        aria-hidden="true"
      />
      <AlertTriangle
        v-else-if="item.variant === 'warning'"
        class="mt-0.5 h-4 w-4 shrink-0 text-warning"
        aria-hidden="true"
      />
      <Info v-else class="mt-0.5 h-4 w-4 shrink-0 text-primary" aria-hidden="true" />
      <div class="min-w-0 flex-1">
        <p class="font-medium leading-tight">{{ item.title }}</p>
        <p v-if="item.description" class="mt-1 text-xs text-muted-foreground">
          {{ item.description }}
        </p>
      </div>
      <button
        type="button"
        :aria-label="t('common.close')"
        class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded text-muted-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
        @click="dismiss(item.id)"
      >
        <X class="h-3.5 w-3.5" aria-hidden="true" />
      </button>
    </div>
  </div>
</template>
