<script setup lang="ts">
import { watchEffect } from 'vue'
import { useI18n } from 'vue-i18n'
import CinekuLogo from '@/components/brand/CinekuLogo.vue'
import ThemeSwitcher from '@/components/common/ThemeSwitcher.vue'
import LanguageSwitcher from '@/components/common/LanguageSwitcher.vue'
import ToastContainer from '@/components/ui/ToastContainer.vue'

const { t, locale } = useI18n()

watchEffect(() => {
  if (typeof document !== 'undefined') {
    document.documentElement.lang = locale.value
  }
})
</script>

<template>
  <div class="flex min-h-screen flex-col bg-background text-foreground">
    <a href="#main-content" class="skip-link">{{ t('a11y.skipToContent') }}</a>

    <header class="flex items-center justify-between border-b border-border bg-surface/60 px-4 py-3.5 backdrop-blur sm:px-8">
      <RouterLink
        to="/"
        class="rounded-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
      >
        <CinekuLogo subtitle="Production Studio" size="md" />
      </RouterLink>
      <div class="flex items-center gap-2">
        <LanguageSwitcher compact />
        <ThemeSwitcher compact />
      </div>
    </header>

    <main id="main-content" class="flex flex-1 items-center justify-center px-4 py-10 sm:px-6">
      <div class="w-full max-w-md space-y-6">
        <div class="text-center">
          <p class="text-xs font-medium tracking-widest text-primary-text uppercase">
            {{ t('brand.tagline') }}
          </p>
        </div>
        <slot />
      </div>
    </main>

    <footer class="border-t border-border px-4 py-4 text-center text-xs text-muted-foreground">
      {{ t('brand.positioning') }}
    </footer>

    <ToastContainer />
  </div>
</template>
