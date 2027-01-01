<script setup lang="ts">
import { ShieldAlert } from 'lucide-vue-next'
import { useI18n } from 'vue-i18n'
import PageContainer from '@/components/common/PageContainer.vue'
import Card from '@/components/ui/Card.vue'
import CardContent from '@/components/ui/CardContent.vue'
import Button from '@/components/ui/Button.vue'

const { t } = useI18n()
</script>

<template>
  <PageContainer size="narrow" class="py-16">
    <Card>
      <CardContent class="flex flex-col items-center py-12 text-center">
        <div class="mb-4 flex h-12 w-12 items-center justify-center rounded-lg border border-destructive/30 bg-destructive-subtle text-destructive">
          <ShieldAlert class="h-6 w-6" aria-hidden="true" />
        </div>
        <p class="font-mono text-xs tracking-wider text-muted-foreground uppercase">403 Forbidden</p>
        <h1 class="mt-1 text-2xl font-semibold text-foreground">{{ t('denied') }}</h1>
        <p class="mt-2 max-w-md text-sm text-muted-foreground">
          {{ t('errors.forbiddenDesc') }}
        </p>
        <div class="mt-6">
          <RouterLink to="/workspaces">
            <Button variant="primary">{{ t('errors.backToWorkspaces') }}</Button>
          </RouterLink>
        </div>
      </CardContent>
    </Card>
  </PageContainer>
</template>
