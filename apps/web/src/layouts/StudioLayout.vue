<script setup lang="ts">
import { watchEffect } from 'vue'
import { useI18n } from 'vue-i18n'
import CinekuLogo from '@/components/brand/CinekuLogo.vue'
import ThemeSwitcher from '@/components/common/ThemeSwitcher.vue'
import LanguageSwitcher from '@/components/common/LanguageSwitcher.vue'
import ToastContainer from '@/components/ui/ToastContainer.vue'

const { locale, t } = useI18n()
watchEffect(() => {
  document.documentElement.lang = locale.value
})
</script>

<template>
  <div class="min-h-screen bg-background text-foreground">
    <a href="#main-content" class="skip-link">{{ t('a11y.skipToContent') }}</a>
    <header class="flex items-center justify-between gap-2 border-b border-border bg-surface/60 px-5 py-4 sm:px-10">
      <RouterLink to="/" class="rounded-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
        <CinekuLogo subtitle="Production Studio" size="md" />
      </RouterLink>
      <div class="flex items-center gap-2">
        <RouterLink
          v-if="$route.path === '/'"
          to="/login"
          class="rounded-md px-3 py-1.5 text-sm font-medium text-primary transition-colors hover:bg-accent"
        >
          {{ t('login') }}
        </RouterLink>
        <LanguageSwitcher compact />
        <ThemeSwitcher compact />
      </div>
    </header>
    <main id="main-content" class="mx-auto max-w-3xl px-5 py-12 sm:py-20">
      <slot />
    </main>
    <ToastContainer />
  </div>
</template>
