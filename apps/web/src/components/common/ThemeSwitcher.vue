<script setup lang="ts">
import { Sun, Moon, Monitor } from 'lucide-vue-next'
import { useI18n } from 'vue-i18n'
import { useTheme, type ThemeMode } from '@/composables/useTheme'

const { mode, setTheme, resolvedTheme, toggleTheme } = useTheme()
const { t } = useI18n()

withDefaults(
  defineProps<{
    compact?: boolean
  }>(),
  {
    compact: false,
  },
)

const options: { value: ThemeMode; icon: typeof Moon; labelKey: string }[] = [
  { value: 'dark', icon: Moon, labelKey: 'appearance.dark' },
  { value: 'light', icon: Sun, labelKey: 'appearance.light' },
  { value: 'system', icon: Monitor, labelKey: 'appearance.system' },
]
</script>

<template>
  <button
    v-if="compact"
    type="button"
    :aria-label="t('theme')"
    class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-border bg-surface text-muted-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
    @click="toggleTheme"
  >
    <Sun v-if="resolvedTheme === 'dark'" class="h-4 w-4" aria-hidden="true" />
    <Moon v-else class="h-4 w-4" aria-hidden="true" />
  </button>
  <div
    v-else
    role="radiogroup"
    :aria-label="t('appearance.themeLabel')"
    class="inline-flex rounded-lg border border-border bg-background p-1"
  >
    <button
      v-for="opt in options"
      :key="opt.value"
      type="button"
      role="radio"
      :aria-checked="mode === opt.value"
      class="inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
      :class="
        mode === opt.value
          ? 'bg-surface-elevated text-foreground shadow-sm'
          : 'text-muted-foreground hover:text-foreground'
      "
      @click="setTheme(opt.value)"
    >
      <component :is="opt.icon" class="h-3.5 w-3.5" aria-hidden="true" />
      <span>{{ t(opt.labelKey) }}</span>
    </button>
  </div>
</template>
