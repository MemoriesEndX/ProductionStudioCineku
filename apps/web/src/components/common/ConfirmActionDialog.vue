<script setup lang="ts">
import Dialog from '@/components/ui/Dialog.vue'
import Button from '@/components/ui/Button.vue'
import { useI18n } from 'vue-i18n'

const open = defineModel<boolean>('open', { default: false })
const { t } = useI18n()

withDefaults(
  defineProps<{
    title: string
    description: string
    confirmLabel?: string
    cancelLabel?: string
    destructive?: boolean
    loading?: boolean
  }>(),
  {
    confirmLabel: undefined,
    cancelLabel: undefined,
    destructive: true,
    loading: false,
  },
)

const emit = defineEmits<{
  confirm: []
}>()
</script>

<template>
  <Dialog v-model:open="open" :title="title" :description="description" max-width="sm">
    <div class="mt-2 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
      <Button variant="outline" :disabled="loading" @click="open = false">
        {{ cancelLabel || t('common.cancel') }}
      </Button>
      <Button
        :variant="destructive ? 'destructive' : 'primary'"
        :loading="loading"
        @click="emit('confirm')"
      >
        {{ confirmLabel || t('common.confirm') }}
      </Button>
    </div>
  </Dialog>
</template>
