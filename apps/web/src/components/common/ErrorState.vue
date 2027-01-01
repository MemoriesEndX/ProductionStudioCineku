<script setup lang="ts">
import { AlertTriangle } from 'lucide-vue-next'
import Button from '@/components/ui/Button.vue'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()

defineProps<{
  title?: string
  description: string
  retryable?: boolean
}>()

const emit = defineEmits<{
  retry: []
}>()
</script>

<template>
  <div
    role="alert"
    class="flex flex-col items-center justify-center rounded-lg border border-destructive/30 bg-destructive-subtle px-6 py-10 text-center"
  >
    <AlertTriangle class="mb-3 h-7 w-7 text-destructive" aria-hidden="true" />
    <h3 class="text-sm font-semibold text-foreground">
      {{ title || t('common.errorTitle') }}
    </h3>
    <p class="mt-1 max-w-md text-sm text-muted-foreground">{{ description }}</p>
    <div class="mt-4 flex flex-wrap items-center justify-center gap-2">
      <Button v-if="retryable" variant="outline" size="sm" @click="emit('retry')">
        {{ t('retry') }}
      </Button>
      <slot name="actions" />
    </div>
  </div>
</template>
