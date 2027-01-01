<script setup lang="ts">
import { onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { RefreshCw } from 'lucide-vue-next'
import { useStatus } from '@/stores/status'
import StatusRow from '@/components/common/StatusRow.vue'
import StudioButton from '@/components/ui/StudioButton.vue'

const env = import.meta.env.VITE_ENVIRONMENT
const status = useStatus()
const { t } = useI18n()
onMounted(status.refresh)
</script>

<template>
  <p class="mb-4 font-mono text-xs uppercase tracking-widest text-muted">{{ t('env') }} / {{ env }}</p>
  <h1 class="text-4xl font-semibold tracking-tight sm:text-6xl">{{ t('title') }}</h1>
  <dl aria-live="polite" class="my-8 border-t">
    <StatusRow name="Frontend · Vue"><span class="text-accent">● {{ t('active') }}</span></StatusRow>
    <StatusRow name="Laravel API">
      <span data-testid="api" :class="status.state === 'connected' ? 'text-accent' : 'text-warning'">{{ t(status.state) }}</span>
    </StatusRow>
    <StatusRow :name="t('version')"><span data-testid="version">{{ status.version }}</span></StatusRow>
  </dl>
  <StudioButton :disabled="status.state === 'checking'" @click="status.refresh">
    <RefreshCw :size="16" :class="{ 'animate-spin': status.state === 'checking' }" />
    {{ t('retry') }}
  </StudioButton>
</template>
