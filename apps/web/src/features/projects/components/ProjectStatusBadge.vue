<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { Archive, CheckCircle2, CircleDashed, PauseCircle, PlayCircle, XCircle } from 'lucide-vue-next'
import type { ProjectStatus } from '../types'

const props = defineProps<{
  status: ProjectStatus
}>()

const { t } = useI18n()

const config = computed(() => {
  switch (props.status) {
    case 'active':
      return {
        icon: PlayCircle,
        classes: 'border-emerald-500/30 bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
      }
    case 'on_hold':
      return {
        icon: PauseCircle,
        classes: 'border-amber-500/30 bg-amber-500/15 text-amber-800 dark:text-amber-300',
      }
    case 'completed':
      return {
        icon: CheckCircle2,
        classes: 'border-sky-500/30 bg-sky-500/15 text-sky-700 dark:text-sky-300',
      }
    case 'cancelled':
      return {
        icon: XCircle,
        classes: 'border-rose-500/30 bg-rose-500/15 text-rose-700 dark:text-rose-300',
      }
    case 'archived':
      return {
        icon: Archive,
        classes: 'border-slate-500/30 bg-slate-500/15 text-slate-700 dark:text-slate-300',
      }
    default:
      return {
        icon: CircleDashed,
        classes: 'border-border bg-card text-foreground',
      }
  }
})
</script>

<template>
  <span
    class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-medium"
    :class="config.classes"
  >
    <component :is="config.icon" class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
    <span>{{ t(`projects.status.${status}`) }}</span>
  </span>
</template>
