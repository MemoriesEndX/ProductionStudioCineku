<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, RouterLink } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { CheckSquare } from 'lucide-vue-next'
import Button from '@/components/ui/Button.vue'
import Badge from '@/components/ui/Badge.vue'
import Card from '@/components/ui/Card.vue'
import PageContainer from '@/components/common/PageContainer.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import { taskApi } from '@/features/tasks/services/taskApi'
import { priorityBadgeVariant } from '@/features/tasks/utils/taskHelpers'
import type { TaskItem } from '@/features/tasks/types'

const route = useRoute()
const { t } = useI18n()

const workspaceId = computed(() => String(route.params.workspace))
const filter = ref('all')
const tasks = ref<TaskItem[]>([])
const loading = ref(true)

const filters = ['all', 'today', 'upcoming', 'overdue', 'in_progress', 'completed']

async function load() {
  loading.value = true
  try {
    const res = await taskApi.myTasks(workspaceId.value, filter.value)
    tasks.value = res.data
  } finally {
    loading.value = false
  }
}

watch(filter, load)
onMounted(load)
</script>

<template>
  <PageContainer>
    <PageHeader :eyebrow="t('nav.groups.workspace')" :title="t('tasks.myTasksTitle')" :description="t('tasks.myTasksDesc')" />

    <div class="flex flex-wrap gap-2">
      <Button
        v-for="f in filters"
        :key="f"
        size="sm"
        :variant="filter === f ? 'primary' : 'outline'"
        @click="filter = f"
      >
        {{ t(`tasks.myFilters.${f}`) }}
      </Button>
    </div>

    <LoadingState v-if="loading" />
    <EmptyState
      v-else-if="tasks.length === 0"
      :icon="CheckSquare"
      :title="t('tasks.emptyMyTasksTitle')"
      :description="t('tasks.emptyMyTasksDesc')"
    />
    <Card v-else class="divide-y divide-border">
      <div v-for="task in tasks" :key="task.id" class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm">
        <div>
          <RouterLink :to="`/w/${workspaceId}/projects/${task.project_id}/tasks/${task.id}`" class="font-medium text-foreground hover:text-primary-text">
            <span class="mr-2 font-mono text-xs text-muted-foreground">{{ task.task_code }}</span>
            {{ task.title }}
          </RouterLink>
          <p class="text-xs text-muted-foreground">{{ task.project?.title }}</p>
        </div>
        <div class="flex items-center gap-2">
          <Badge variant="outline">{{ task.status?.name }}</Badge>
          <Badge :variant="priorityBadgeVariant(task.priority)">{{ t(`tasks.priority.${task.priority}`) }}</Badge>
          <span v-if="task.due_date" class="text-xs text-muted-foreground">{{ task.due_date }}</span>
        </div>
      </div>
    </Card>
  </PageContainer>
</template>
