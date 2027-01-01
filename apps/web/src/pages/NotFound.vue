<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { Film } from 'lucide-vue-next'
import Button from '@/components/ui/Button.vue'

const { t } = useI18n()
</script>

<template>
  <div class="flex flex-col items-center justify-center py-16 text-center">
    <div class="mb-4 flex h-12 w-12 items-center justify-center rounded-lg border border-border bg-surface text-muted-foreground">
      <Film class="h-6 w-6" aria-hidden="true" />
    </div>
    <h1 class="mt-1 text-3xl font-semibold tracking-tight text-foreground">
      404 · {{ t('missing') }}
    </h1>
    <p class="mt-2 max-w-md text-sm text-muted-foreground">{{ t('errors.notFoundDesc') }}</p>
    <div class="mt-6">
      <RouterLink to="/">
        <Button variant="outline">{{ t('home') }}</Button>
      </RouterLink>
    </div>
  </div>
</template>
