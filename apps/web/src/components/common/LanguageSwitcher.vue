<script setup lang="ts">
import { useI18n } from 'vue-i18n'

const { locale, t } = useI18n()

withDefaults(
  defineProps<{
    compact?: boolean
  }>(),
  {
    compact: false,
  },
)

function setLocale(next: 'id-ID' | 'en-US') {
  locale.value = next
  if (typeof localStorage !== 'undefined') {
    localStorage.setItem('cineku:locale', next)
  }
}
</script>

<template>
  <button
    v-if="compact"
    type="button"
    :title="t('appearance.languageLabel')"
    class="inline-flex h-8 items-center justify-center rounded-md border border-border bg-surface px-2.5 text-xs font-semibold text-foreground transition-colors hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
    @click="setLocale(locale === 'id-ID' ? 'en-US' : 'id-ID')"
  >
    {{ locale === 'id-ID' ? 'EN' : 'ID' }}
  </button>
  <div
    v-else
    role="radiogroup"
    :aria-label="t('appearance.languageLabel')"
    class="inline-flex rounded-lg border border-border bg-background p-1"
  >
    <button
      type="button"
      role="radio"
      :aria-checked="locale === 'id-ID'"
      class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors"
      :class="
        locale === 'id-ID'
          ? 'bg-surface-elevated text-foreground shadow-sm'
          : 'text-muted-foreground hover:text-foreground'
      "
      @click="setLocale('id-ID')"
    >
      Indonesia (id-ID)
    </button>
    <button
      type="button"
      role="radio"
      :aria-checked="locale === 'en-US'"
      class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors"
      :class="
        locale === 'en-US'
          ? 'bg-surface-elevated text-foreground shadow-sm'
          : 'text-muted-foreground hover:text-foreground'
      "
      @click="setLocale('en-US')"
    >
      English (en-US)
    </button>
  </div>
</template>
