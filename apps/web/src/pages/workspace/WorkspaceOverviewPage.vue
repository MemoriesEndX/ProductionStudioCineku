<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { Settings, Users, Mail, Film, ShieldCheck, Globe, Plus, ArrowRight, CheckSquare, AlertTriangle } from 'lucide-vue-next'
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
import Badge from '@/components/ui/Badge.vue'
import Skeleton from '@/components/ui/Skeleton.vue'
import ProjectCard from '@/features/projects/components/ProjectCard.vue'
import { projectApi } from '@/features/projects/services/projectApi'
import type { ProjectSummary } from '@/features/projects/types'
import { useWorkspace } from '@/stores/workspace'
import { usePermissions } from '@/composables/usePermissions'

const studio = useWorkspace()
const { can } = usePermissions()
const { t } = useI18n()

const w = computed(() => studio.current)
const summary = ref<ProjectSummary | null>(null)
const loadingSummary = ref(false)
let generation = 0

async function loadSummary() {
  if (!w.value || !can('projects.view')) {
    summary.value = null
    return
  }
  generation++
  const ticket = generation
  loadingSummary.value = true
  try {
    const data = await projectApi.summary(w.value.id)
    if (ticket === generation) {
      summary.value = data
    }
  } catch {
    if (ticket === generation) {
      summary.value = null
    }
  } finally {
    if (ticket === generation) {
      loadingSummary.value = false
    }
  }
}

onMounted(loadSummary)
watch(() => w.value?.id, loadSummary)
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
            <CardDescription class="flex items-center gap-1.5 text-xs uppercase tracking-wider">
              <Film class="h-3.5 w-3.5 text-primary" aria-hidden="true" />
              <span>{{ t('overview.productionsTitle') }}</span>
            </CardDescription>
            <CardTitle class="text-lg">
              <template v-if="summary">
                {{ t('overview.projectCounts', { total: summary.accessible_count, active: summary.active_count }) }}
              </template>
              <template v-else>—</template>
            </CardTitle>
          </CardHeader>
          <CardContent>
            <RouterLink :to="`/w/${w.id}/projects`" class="inline-flex items-center gap-1 text-xs text-[var(--primary-text)] hover:underline">
              <span>{{ t('overview.viewAllProjects') }}</span>
              <ArrowRight class="h-3 w-3" aria-hidden="true" />
            </RouterLink>
          </CardContent>
        </Card>
      </div>

      <!-- Recent Projects (Phase 5) -->
      <PermissionGate permission="projects.view">
        <div class="space-y-4">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-lg font-semibold text-foreground">{{ t('overview.recentProjects') }}</h2>
            <div class="flex items-center gap-2">
              <RouterLink :to="`/w/${w.id}/projects`">
                <Button variant="outline" size="sm">
                  <span>{{ t('overview.viewAllProjects') }}</span>
                </Button>
              </RouterLink>
              <PermissionGate permission="projects.create">
                <RouterLink :to="`/w/${w.id}/projects/new`">
                  <Button size="sm">
                    <Plus class="h-4 w-4" aria-hidden="true" />
                    <span>{{ t('projects.createAction') }}</span>
                  </Button>
                </RouterLink>
              </PermissionGate>
            </div>
          </div>

          <div v-if="loadingSummary" class="grid gap-4 sm:grid-cols-2">
            <Skeleton v-for="i in 2" :key="i" class="h-44 w-full rounded-[var(--radius-lg)]" />
          </div>

          <EmptyState
            v-else-if="!summary || summary.recent_projects.length === 0"
            :icon="Film"
            :title="t('projects.emptyTitle')"
            :description="t('projects.emptyDesc')"
          >
            <template #action>
              <PermissionGate permission="projects.create">
                <RouterLink :to="`/w/${w.id}/projects/new`">
                  <Button size="sm">
                    <Plus class="h-4 w-4" aria-hidden="true" />
                    <span>{{ t('projects.createAction') }}</span>
                  </Button>
                </RouterLink>
              </PermissionGate>
            </template>
          </EmptyState>

          <div v-else class="grid gap-4 sm:grid-cols-2">
            <ProjectCard
              v-for="project in summary.recent_projects"
              :key="project.id"
              :project="project"
              :workspace-id="w.id"
            />
          </div>

          <!-- Upcoming Milestones -->
          <Card v-if="summary && summary.upcoming_milestones.length > 0">
            <CardHeader>
              <CardTitle class="flex items-center gap-2 text-base">
                <CheckSquare class="h-4 w-4 text-primary" aria-hidden="true" />
                <span>{{ t('overview.upcomingMilestones') }}</span>
              </CardTitle>
            </CardHeader>
            <CardContent class="divide-y divide-border p-0">
              <RouterLink
                v-for="m in summary.upcoming_milestones"
                :key="m.id"
                :to="`/w/${w.id}/projects/${m.project_id}/milestones`"
                class="flex items-center justify-between gap-3 px-6 py-3 text-sm transition-colors hover:bg-muted/30"
              >
                <div class="flex items-center gap-2">
                  <span class="font-medium text-foreground">{{ m.title }}</span>
                  <Badge v-if="m.is_overdue" variant="destructive" class="gap-1 text-[10px]">
                    <AlertTriangle class="h-3 w-3" aria-hidden="true" />
                    <span>{{ t('projects.milestones.overdue') }}</span>
                  </Badge>
                </div>
                <span class="font-mono text-xs text-muted-foreground">{{ m.due_date }}</span>
              </RouterLink>
            </CardContent>
          </Card>
        </div>
      </PermissionGate>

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
