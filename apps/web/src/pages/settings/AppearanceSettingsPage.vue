<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import PageContainer from '@/components/common/PageContainer.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import ThemeSwitcher from '@/components/common/ThemeSwitcher.vue'
import LanguageSwitcher from '@/components/common/LanguageSwitcher.vue'
import Card from '@/components/ui/Card.vue'
import CardHeader from '@/components/ui/CardHeader.vue'
import CardTitle from '@/components/ui/CardTitle.vue'
import CardDescription from '@/components/ui/CardDescription.vue'
import CardContent from '@/components/ui/CardContent.vue'
import Switch from '@/components/ui/Switch.vue'
import Alert from '@/components/ui/Alert.vue'

const { t } = useI18n()

const SIDEBAR_KEY = 'cineku:sidebar-collapsed'
const sidebarCollapsed = ref(
  typeof localStorage !== 'undefined' && localStorage.getItem(SIDEBAR_KEY) === 'true',
)

function updateSidebarPref(val: boolean) {
  sidebarCollapsed.value = val
  if (typeof localStorage !== 'undefined') {
    localStorage.setItem(SIDEBAR_KEY, String(val))
  }
}
</script>

<template>
  <PageContainer size="narrow">
    <PageHeader
      :eyebrow="t('nav.groups.settings')"
      :title="t('appearance.title')"
      :description="t('appearance.description')"
    />

    <div class="space-y-6">
      <Alert variant="info">
        {{ t('appearance.localNotice') }}
      </Alert>

      <Card>
        <CardHeader>
          <CardTitle>{{ t('appearance.themeLabel') }}</CardTitle>
          <CardDescription>{{ t('appearance.themeDesc') }}</CardDescription>
        </CardHeader>
        <CardContent>
          <ThemeSwitcher />
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>{{ t('appearance.languageLabel') }}</CardTitle>
          <CardDescription>{{ t('appearance.languageDesc') }}</CardDescription>
        </CardHeader>
        <CardContent>
          <LanguageSwitcher />
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>{{ t('appearance.sidebarTitle') }}</CardTitle>
          <CardDescription>{{ t('appearance.sidebarDesc') }}</CardDescription>
        </CardHeader>
        <CardContent class="flex items-center justify-between gap-4">
          <span class="text-sm text-foreground">{{ t('appearance.sidebarToggleLabel') }}</span>
          <Switch
            :model-value="sidebarCollapsed"
            :aria-label="t('appearance.sidebarToggleLabel')"
            @update:model-value="updateSidebarPref"
          />
        </CardContent>
      </Card>
    </div>
  </PageContainer>
</template>
