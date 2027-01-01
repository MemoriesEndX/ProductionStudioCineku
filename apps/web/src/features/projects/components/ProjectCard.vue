<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { Calendar, CheckSquare, Lock, Users } from 'lucide-vue-next'
import Badge from '@/components/ui/Badge.vue'
import Card from '@/components/ui/Card.vue'
import CardContent from '@/components/ui/CardContent.vue'
import ProjectStatusBadge from './ProjectStatusBadge.vue'
import type { Project } from '../types'
import {
  calculateMilestoneProgress,
  getProjectAccentClass,
  getProjectInitials,
  TAG_COLOR_CLASSES,
} from '../utils/projectHelpers'

const props = defineProps<{
  project: Project
  workspaceId: string
}>()

const { t } = useI18n()

const initials = computed(() => getProjectInitials(props.project.title))
const accentClass = computed(() => getProjectAccentClass(props.project.id))
const milestoneProgress = computed(() =>
  props.project.milestones_summary
    ? calculateMilestoneProgress(
        props.project.milestones_summary.total,
        props.project.milestones_summary.completed,
      )
    : null,
)
</script>

<template>
  <RouterLink
    :to="`/w/${workspaceId}/projects/${project.id}`"
    class="group block rounded-[var(--radius-lg)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
  >
    <Card class="h-full overflow-hidden transition-colors group-hover:border-primary/50">
      <div
        class="flex items-center justify-between border-b bg-gradient-to-br px-4 py-3"
        :class="accentClass"
      >
        <div class="flex items-center gap-3">
          <div
            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-[var(--radius-md)] border border-border/60 bg-background/80 font-mono text-sm font-semibold text-foreground"
            aria-hidden="true"
          >
            {{ initials }}
          </div>
          <div>
            <p class="font-mono text-xs text-muted-foreground">
              {{ project.project_code }}
            </p>
            <p class="text-xs font-medium text-foreground/85">
              {{ t(`projects.types.${project.project_type}`) }}
            </p>
          </div>
        </div>

        <div class="flex items-center gap-1.5">
          <Lock
            v-if="project.visibility === 'restricted'"
            class="h-3.5 w-3.5 text-muted-foreground"
            :aria-label="t('projects.visibility.restricted')"
          />
          <ProjectStatusBadge :status="project.status" />
        </div>
      </div>

      <CardContent class="flex flex-col gap-3 p-4">
        <div>
          <h3 class="line-clamp-1 text-base font-semibold text-foreground group-hover:text-[var(--primary-text)]">
            {{ project.title }}
          </h3>
          <p v-if="project.logline" class="mt-1 line-clamp-2 text-xs text-muted-foreground">
            {{ project.logline }}
          </p>
          <p v-else class="mt-1 text-xs italic text-muted-foreground/70">
            {{ t('projects.noLogline') }}
          </p>
        </div>

        <div class="flex flex-wrap items-center gap-1.5">
          <Badge variant="outline" class="text-[11px]">
            {{ t(`projects.lifecycle.${project.lifecycle_stage}`) }}
          </Badge>
          <span
            v-for="tag in (project.tags ?? []).slice(0, 3)"
            :key="tag.id"
            class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-medium"
            :class="TAG_COLOR_CLASSES[tag.color]"
          >
            {{ tag.name }}
          </span>
        </div>

        <div class="mt-auto flex flex-wrap items-center justify-between gap-2 border-t border-border/60 pt-3 text-xs text-muted-foreground">
          <span class="inline-flex items-center gap-1">
            <Calendar class="h-3.5 w-3.5" aria-hidden="true" />
            <span>{{ project.target_completion_date || project.start_date || t('projects.unscheduled') }}</span>
          </span>
          <div class="flex items-center gap-3">
            <span v-if="project.members_count !== undefined" class="inline-flex items-center gap-1">
              <Users class="h-3.5 w-3.5" aria-hidden="true" />
              <span>{{ project.members_count }}</span>
            </span>
            <span
              v-if="milestoneProgress && milestoneProgress.total > 0"
              class="inline-flex items-center gap-1"
            >
              <CheckSquare class="h-3.5 w-3.5" aria-hidden="true" />
              <span>{{ milestoneProgress.completed }}/{{ milestoneProgress.total }}</span>
            </span>
          </div>
        </div>
      </CardContent>
    </Card>
  </RouterLink>
</template>
