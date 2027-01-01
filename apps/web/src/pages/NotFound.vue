<script setup lang="ts">
import { useI18n } from 'vue-i18n'
const { t } = useI18n()
</script>

<template>
  <h1 class="mb-6 text-3xl">404 · {{ t('missing') }}</h1>
  <RouterLink class="text-accent underline" to="/">{{ t('home') }}</RouterLink>
</template>
