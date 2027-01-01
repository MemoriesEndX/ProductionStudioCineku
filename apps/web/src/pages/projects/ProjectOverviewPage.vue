<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Calendar, CheckCircle2, CheckSquare, Film, GitBranch, Users } from 'lucide-vue-next'
import Card from '@/components/ui/Card.vue'
import CardHeader from '@/components/ui/CardHeader.vue'
import CardTitle from '@/components/ui/CardTitle.vue'
import CardDescription from '@/components/ui/CardDescription.vue'
import CardContent from '@/components/ui/CardContent.vue'
import Badge from '@/components/ui/Badge.vue'
import Button from '@/components/ui/Button.vue'
import ProjectShellLayout from '@/features/projects/components/ProjectShellLayout.vue'
import { calculateMilestoneProgress, TAG_COLOR_CLASSES } from '@/features/projects/utils/projectHelpers'
import type { Project } from '@/features/projects/types'

const route = useRoute()
const { t } = useI18n()
const workspaceId = computed(() => String(route.params.workspace))

function progressFor(project: Project) {
  const s = project.milestones_summary
  if (!s) return calculateMilestoneProgress(0, 0)
  return calculateMilestoneProgress(s.total, s.completed)
}

function currentPhaseFor(project: Project) {
  const phases = project.phases ?? []
  return (
    phases.find((p) => p.status === 'in_progress') ??
    phases.find((p) => p.code === project.lifecycle_stage) ??
    phases[0] ??
    null
  )
}
</script>

<template>
  <ProjectShellLayout v-slot="{ project }">
    <div class="space-y-6">
      <!-- Key Project Metrics (Real Data Only) -->
      <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <Card>
          <CardHeader class="pb-2">
            <CardDescription class="flex items-center gap-1.5 text-xs uppercase tracking-wider">
              <GitBranch class="h-3.5 w-3.5 text-primary" aria-hidden="true" />
              <span>{{ t('projects.overview.currentPhase') }}</span>
            </CardDescription>
            <CardTitle class="text-base">
              {{
                currentPhaseFor(project)?.name ||
                t(`projects.lifecycle.${project.lifecycle_stage}`)
              }}
            </CardTitle>
          </CardHeader>
          <CardContent>
            <p class="text-xs text-muted-foreground">
              {{ t(`projects.lifecycle.${project.lifecycle_stage}`) }}
            </p>
          </CardContent>
        </Card>

        <Card>
          <CardHeader class="pb-2">
            <CardDescription class="flex items-center gap-1.5 text-xs uppercase tracking-wider">
              <CheckSquare class="h-3.5 w-3.5 text-primary" aria-hidden="true" />
              <span>{{ t('projects.overview.milestoneCompletion') }}</span>
            </CardDescription>
            <CardTitle class="text-base">
              <template v-if="progressFor(project).total > 0">
                {{ progressFor(project).completed }} / {{ progressFor(project).total }}
                ({{ progressFor(project).percentage }}%)
              </template>
              <template v-else>
                {{ t('projects.overview.noMilestones') }}
              </template>
            </CardTitle>
          </CardHeader>
          <CardContent>
            <div
              v-if="progressFor(project).total > 0"
              class="h-1.5 w-full overflow-hidden rounded-full bg-muted"
              role="progressbar"
              :aria-valuenow="progressFor(project).percentage"
              aria-valuemin="0"
              aria-valuemax="100"
            >
              <div
                class="h-full bg-primary transition-all"
                :style="{ width: `${progressFor(project).percentage}%` }"
              />
            </div>
            <p v-else class="text-xs text-muted-foreground">
              {{ t('projects.overview.addMilestoneHint') }}
            </p>
          </CardContent>
        </Card>

        <Card>
          <CardHeader class="pb-2">
            <CardDescription class="flex items-center gap-1.5 text-xs uppercase tracking-wider">
              <Users class="h-3.5 w-3.5 text-primary" aria-hidden="true" />
              <span>{{ t('projects.overview.teamMembers') }}</span>
            </CardDescription>
            <CardTitle class="text-base">
              {{ project.members_count ?? 0 }}
            </CardTitle>
          </CardHeader>
          <CardContent>
            <RouterLink
              :to="`/w/${workspaceId}/projects/${project.id}/members`"
              class="text-xs text-[var(--primary-text)] hover:underline"
            >
              {{ t('projects.overview.manageMembers') }}
            </RouterLink>
          </CardContent>
        </Card>

        <Card>
          <CardHeader class="pb-2">
            <CardDescription class="flex items-center gap-1.5 text-xs uppercase tracking-wider">
              <Calendar class="h-3.5 w-3.5 text-primary" aria-hidden="true" />
              <span>{{ t('projects.overview.plannedDates') }}</span>
            </CardDescription>
            <CardTitle class="text-base font-mono">
              {{ project.start_date || '—' }} → {{ project.target_completion_date || '—' }}
            </CardTitle>
          </CardHeader>
          <CardContent>
            <p class="text-xs text-muted-foreground">
              {{
                project.settings
                  ? `${project.settings.frame_rate} fps · ${project.settings.aspect_ratio}`
                  : '24 fps · 16:9'
              }}
            </p>
          </CardContent>
        </Card>
      </div>

      <!-- Summary & Synopsis -->
      <div class="grid gap-6 lg:grid-cols-3">
        <Card class="lg:col-span-2">
          <CardHeader>
            <CardTitle class="flex items-center gap-2">
              <Film class="h-4 w-4 text-primary" aria-hidden="true" />
              <span>{{ t('projects.overview.summaryTitle') }}</span>
            </CardTitle>
          </CardHeader>
          <CardContent class="space-y-4">
            <div>
              <h3 class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                {{ t('projects.fields.logline') }}
              </h3>
              <p class="mt-1 text-sm text-foreground">
                {{ project.logline || t('projects.noLogline') }}
              </p>
            </div>
            <div>
              <h3 class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                {{ t('projects.fields.synopsis') }}
              </h3>
              <p class="mt-1 whitespace-pre-line text-sm text-muted-foreground">
                {{ project.synopsis || t('projects.noSynopsis') }}
              </p>
            </div>
            <div v-if="(project.tags ?? []).length > 0">
              <h3 class="mb-2 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                {{ t('projects.fields.tags') }}
              </h3>
              <div class="flex flex-wrap gap-1.5">
                <span
                  v-for="tag in project.tags"
                  :key="tag.id"
                  class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium"
                  :class="TAG_COLOR_CLASSES[tag.color]"
                >
                  {{ tag.name }}
                </span>
              </div>
            </div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>{{ t('projects.overview.lifecycleTitle') }}</CardTitle>
            <CardDescription>{{ t('projects.overview.lifecycleDesc') }}</CardDescription>
          </CardHeader>
          <CardContent class="space-y-2.5">
            <div
              v-for="phase in project.phases ?? []"
              :key="phase.id"
              class="flex items-center justify-between rounded-[var(--radius-md)] border border-border/60 px-3 py-2 text-xs"
            >
              <div class="flex items-center gap-2">
                <CheckCircle2
                  class="h-3.5 w-3.5"
                  :class="
                    phase.status === 'completed'
                      ? 'text-emerald-500'
                      : phase.status === 'in_progress'
                        ? 'text-primary'
                        : 'text-muted-foreground/50'
                  "
                  aria-hidden="true"
                />
                <span class="font-medium text-foreground">
                  {{ phase.name || phase.code }}
                </span>
              </div>
              <Badge variant="outline" class="text-[10px]">
                {{ t(`projects.phaseStatus.${phase.status}`) }}
              </Badge>
            </div>
            <div class="pt-2">
              <RouterLink :to="`/w/${workspaceId}/projects/${project.id}/phases`">
                <Button variant="outline" size="sm" class="w-full">
                  {{ t('projects.overview.managePhases') }}
                </Button>
              </RouterLink>
            </div>
          </CardContent>
        </Card>
      </div>
    </div>
  </ProjectShellLayout>
</template>
