<script setup lang="ts">
import { watchEffect } from 'vue'
import { Clapperboard, Sun, Moon } from 'lucide-vue-next'
import { useI18n } from 'vue-i18n'
import { useTheme } from '@/composables/useTheme'
import StudioButton from '@/components/ui/StudioButton.vue'

const { locale, t } = useI18n()
const { dark } = useTheme()
watchEffect(() => { document.documentElement.lang = locale.value })
</script>

<template>
  <header class="flex items-center gap-2 border-b px-5 py-5 sm:px-12">
    <Clapperboard class="text-accent" :size="30" />
    <div class="mr-auto leading-tight">
      <strong class="text-xl tracking-tight">Cine<span class="text-accent">KU</span></strong>
      <span class="block text-xs sm:ml-3 sm:inline sm:text-sm">Production Studio</span>
    </div>
    <RouterLink v-if="$route.path === '/'" to="/login" class="text-accent">Masuk</RouterLink>
    <StudioButton @click="locale = locale === 'id-ID' ? 'en-US' : 'id-ID'">
      {{ locale === 'id-ID' ? 'EN' : 'ID' }}
    </StudioButton>
    <StudioButton :aria-label="t('theme')" @click="dark = !dark">
      <Sun v-if="dark" :size="17" /><Moon v-else :size="17" />
    </StudioButton>
  </header>
  <main class="mx-auto max-w-3xl px-5 py-14 sm:py-24"><slot /></main>
</template>
