<script setup lang="ts">
import {
  DialogClose,
  DialogContent,
  DialogDescription,
  DialogOverlay,
  DialogPortal,
  DialogRoot,
  DialogTitle,
} from 'reka-ui'
import { X } from 'lucide-vue-next'
import { useI18n } from 'vue-i18n'
import { cn } from '@/utils/cn'

const open = defineModel<boolean>('open', { default: false })
const { t } = useI18n()

const props = withDefaults(
  defineProps<{
    title?: string
    description?: string
    maxWidth?: 'sm' | 'md' | 'lg'
    class?: string
  }>(),
  {
    title: undefined,
    description: undefined,
    maxWidth: 'md',
    class: undefined,
  },
)
</script>

<template>
  <DialogRoot v-model:open="open">
    <DialogPortal>
      <DialogOverlay class="fixed inset-0 z-[50] bg-overlay backdrop-blur-[2px]" />
      <DialogContent
        :class="
          cn(
            'fixed top-1/2 left-1/2 z-[50] w-[calc(100%-2rem)] -translate-x-1/2 -translate-y-1/2 rounded-lg border border-border bg-surface p-6 text-foreground shadow-lg focus:outline-none',
            maxWidth === 'sm' && 'max-w-sm',
            maxWidth === 'md' && 'max-w-lg',
            maxWidth === 'lg' && 'max-w-2xl',
            props.class,
          )
        "
      >
        <div v-if="title || description" class="mb-4 flex items-start justify-between gap-4">
          <div class="space-y-1">
            <DialogTitle v-if="title" class="text-base font-semibold leading-tight">
              {{ title }}
            </DialogTitle>
            <DialogDescription v-if="description" class="text-sm text-muted-foreground">
              {{ description }}
            </DialogDescription>
          </div>
          <DialogClose
            :aria-label="t('common.close')"
            class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
          >
            <X class="h-4 w-4" aria-hidden="true" />
          </DialogClose>
        </div>
        <slot />
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>
