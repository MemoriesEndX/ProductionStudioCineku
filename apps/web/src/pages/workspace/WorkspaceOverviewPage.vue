<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { Settings, Users, Mail, Film, ShieldCheck, Globe } from 'lucide-vue-next'
import PageContainer from '@/components/common/PageContainer.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import StatusBadge from '@/components/common/StatusBadge.vue'
import RoleBadge from '@/components/common/RoleBadge.vue'
import PermissionGate from '@/components/common/PermissionGate.vue'
import Card from '@/components/ui/Card.vue'
import CardHeader from '@/components/ui/CardHeader.vue'
import CardTitle from '@/components/ui/CardTitle.vue'
import CardDescription from '@/components/ui/CardDescription.vue'
import CardContent from '@/components/ui/CardContent.vue'
import Button from '@/components/ui/Button.vue'
import { useWorkspace } from '@/stores/workspace'

const studio = useWorkspace()
const { t } = useI18n()

const w = computed(() => studio.current)
</script>

<template>
  <PageContainer v-if="w">
    <PageHeader
      :eyebrow="`${t('nav.groups.workspace')} / ${w.slug}`"
      :title="w.name"
      :description="w.description || t('overview.welcome')"
    >
      <template #actions>
        <StatusBadge status="active" :label="t('overview.statusActive')" />
        <RoleBadge
          :name="w.owner ? t('roles.owner') : t('overview.memberRole')"
          :owner="w.owner"
        />
      </template>
    </PageHeader>

    <div class="space-y-6">
      <!-- Real Workspace Metadata Summary -->
      <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <Card>
          <CardHeader class="pb-2">
            <CardDescription class="flex items-center gap-1.5 text-xs uppercase tracking-wider">
              <ShieldCheck class="h-3.5 w-3.5 text-primary" aria-hidden="true" />
              <span>{{ t('overview.yourAccess') }}</span>
            </CardDescription>
            <CardTitle class="text-lg">
              {{ w.owner ? t('roles.owner') : t('overview.memberRole') }}
            </CardTitle>
          </CardHeader>
          <CardContent>
            <p class="text-xs text-muted-foreground">
              {{ t('overview.permissionCount', { count: w.permissions.length }) }}
            </p>
          </CardContent>
        </Card>

        <Card>
          <CardHeader class="pb-2">
            <CardDescription class="flex items-center gap-1.5 text-xs uppercase tracking-wider">
              <Globe class="h-3.5 w-3.5 text-primary" aria-hidden="true" />
              <span>{{ t('overview.regionalDefaults') }}</span>
            </CardDescription>
            <CardTitle class="text-lg font-mono">
              {{ w.default_currency }} · {{ w.locale }}
            </CardTitle>
          </CardHeader>
          <CardContent>
            <p class="text-xs text-muted-foreground">{{ w.timezone }}</p>
          </CardContent>
        </Card>

        <Card class="sm:col-span-2 lg:col-span-1">
          <CardHeader class="pb-2">
            <CardDescription class="text-xs uppercase tracking-wider">
              {{ t('overview.invitationsPolicy') }}
            </CardDescription>
            <CardTitle class="text-lg">
              {{ w.settings?.allow_invitations ? t('overview.invitationsAllowed') : t('overview.invitationsDisabled') }}
            </CardTitle>
          </CardHeader>
          <CardContent>
            <p class="text-xs text-muted-foreground">
              {{ t('overview.weekStart', { day: w.settings?.week_start ?? 1 }) }}
            </p>
          </CardContent>
        </Card>
      </div>

      <!-- Film Projects Empty State (Phase 5) -->
      <EmptyState
        :icon="Film"
        :title="t('overview.productionsTitle')"
        :description="t('overview.productionsEmptyDesc')"
      />

      <!-- Quick Actions (Permission-aware) -->
      <Card>
        <CardHeader>
          <CardTitle>{{ t('overview.quickActions') }}</CardTitle>
          <CardDescription>{{ t('overview.quickActionsDesc') }}</CardDescription>
        </CardHeader>
        <CardContent class="flex flex-wrap gap-2.5">
          <PermissionGate permission="workspace.update">
            <RouterLink :to="`/w/${w.id}/settings`">
              <Button variant="outline" size="sm">
                <Settings class="h-4 w-4" aria-hidden="true" />
                <span>{{ t('nav.workspaceSettings') }}</span>
              </Button>
            </RouterLink>
          </PermissionGate>

          <PermissionGate permission="workspace.members.manage">
            <RouterLink :to="`/w/${w.id}/settings/members`">
              <Button variant="outline" size="sm">
                <Users class="h-4 w-4" aria-hidden="true" />
                <span>{{ t('nav.members') }}</span>
              </Button>
            </RouterLink>
            <RouterLink :to="`/w/${w.id}/settings/invitations`">
              <Button variant="outline" size="sm">
                <Mail class="h-4 w-4" aria-hidden="true" />
                <span>{{ t('nav.invitations') }}</span>
              </Button>
            </RouterLink>
          </PermissionGate>
        </CardContent>
      </Card>
    </div>
  </PageContainer>
</template>
