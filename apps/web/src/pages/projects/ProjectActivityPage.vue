<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Activity, History } from 'lucide-vue-next'
import ProjectShellLayout from '@/features/projects/components/ProjectShellLayout.vue'
import Card from '@/components/ui/Card.vue'
import CardHeader from '@/components/ui/CardHeader.vue'
import CardTitle from '@/components/ui/CardTitle.vue'
import CardContent from '@/components/ui/CardContent.vue'
import Badge from '@/components/ui/Badge.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import { projectApi } from '@/features/projects/services/projectApi'
import type { ProjectActivity, ProjectStatusHistory } from '@/features/projects/types'

const route = useRoute()
const { t } = useI18n()

const workspaceId = computed(() => String(route.params.workspace))
const projectId = computed(() => String(route.params.project))

const history = ref<ProjectStatusHistory[]>([])
const activities = ref<ProjectActivity[]>([])
const loading = ref(true)
const activityForbidden = ref(false)

async function loadData() {
  loading.value = true
  activityForbidden.value = false
  try {
    const hRes = await projectApi.listStatusHistory(workspaceId.value, projectId.value)
    history.value = hRes.data
    try {
      const aRes = await projectApi.listActivity(workspaceId.value, projectId.value)
      activities.value = aRes.data
    } catch {
      activityForbidden.value = true
    }
  } finally {
    loading.value = false
  }
}

onMounted(loadData)
watch([workspaceId, projectId], loadData)
</script>

<template>
  <ProjectShellLayout>
    <LoadingState v-if="loading" :label="t('common.loading')" />

    <div v-else class="grid gap-6 lg:grid-cols-2">
      <Card>
        <CardHeader>
          <CardTitle class="flex items-center gap-2">
            <History class="h-4 w-4 text-primary" aria-hidden="true" />
            <span>{{ t('projects.activity.statusHistoryTitle') }}</span>
          </CardTitle>
        </CardHeader>
        <CardContent>
          <EmptyState
            v-if="history.length === 0"
            :icon="History"
            :title="t('projects.activity.emptyHistoryTitle')"
            :description="t('projects.activity.emptyHistoryDesc')"
          />
          <div v-else class="space-y-3">
            <div
              v-for="item in history"
              :key="item.id"
              class="rounded-[var(--radius-md)] border border-border/70 p-3 text-xs"
            >
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-1.5 font-medium">
                  <Badge variant="outline">{{ t(`projects.status.${item.from_status}`) }}</Badge>
                  <span aria-hidden="true">→</span>
                  <Badge>{{ t(`projects.status.${item.to_status}`) }}</Badge>
                </div>
                <span class="font-mono text-muted-foreground">
                  {{ new Date(item.changed_at).toLocaleString() }}
                </span>
              </div>
              <p v-if="item.actor" class="mt-1.5 text-muted-foreground">
                {{ item.actor.name }}
              </p>
              <p v-if="item.reason" class="mt-1 italic text-foreground/90">
                "{{ item.reason }}"
              </p>
            </div>
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle class="flex items-center gap-2">
            <Activity class="h-4 w-4 text-primary" aria-hidden="true" />
            <span>{{ t('projects.activity.feedTitle') }}</span>
          </CardTitle>
        </CardHeader>
        <CardContent>
          <p v-if="activityForbidden" class="text-xs text-muted-foreground">
            {{ t('projects.activity.restricted') }}
          </p>
          <EmptyState
            v-else-if="activities.length === 0"
            :icon="Activity"
            :title="t('projects.activity.emptyFeedTitle')"
            :description="t('projects.activity.emptyFeedDesc')"
          />
          <div v-else class="space-y-3">
            <div
              v-for="act in activities"
              :key="act.id"
              class="rounded-[var(--radius-md)] border border-border/70 p-3 text-xs"
            >
              <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="font-medium text-foreground">
                  {{ act.event_name || `${act.entity_type}.${act.action}` }}
                </span>
                <span class="font-mono text-muted-foreground">
                  {{ new Date(act.occurred_at).toLocaleString() }}
                </span>
              </div>
              <p v-if="act.actor" class="mt-1 text-muted-foreground">
                {{ act.actor.name }}
              </p>
              <p v-if="act.metadata?.entity_title" class="mt-1 text-muted-foreground">
                {{ act.metadata.entity_title }}
              </p>
            </div>
          </div>
        </CardContent>
      </Card>
    </div>
  </ProjectShellLayout>
</template>
