<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute, RouterLink } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { ArrowLeft, Plus } from 'lucide-vue-next'
import Button from '@/components/ui/Button.vue'
import Badge from '@/components/ui/Badge.vue'
import Card from '@/components/ui/Card.vue'
import Input from '@/components/ui/Input.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import PermissionGate from '@/components/common/PermissionGate.vue'
import ProjectShellLayout from '@/features/projects/components/ProjectShellLayout.vue'
import { taskApi } from '@/features/tasks/services/taskApi'
import { useToast } from '@/composables/useToast'
import type { TaskStatusCategory, TaskWorkflow } from '@/features/tasks/types'

const route = useRoute()
const { t } = useI18n()
const toast = useToast()

const workspaceId = computed(() => String(route.params.workspace))
const projectId = computed(() => String(route.params.project))

const workflow = ref<TaskWorkflow | null>(null)
const loading = ref(true)
const newName = ref('')
const newCategory = ref<TaskStatusCategory>('active')

async function load() {
  loading.value = true
  try {
    workflow.value = await taskApi.workflow(workspaceId.value, projectId.value)
  } finally {
    loading.value = false
  }
}

async function addStatus() {
  if (!newName.value.trim()) return
  try {
    await taskApi.createStatus(workspaceId.value, projectId.value, {
      name: newName.value.trim(),
      color: 'indigo',
      category: newCategory.value,
    })
    newName.value = ''
    toast.success(t('tasks.toasts.statusAdded'))
    await load()
  } catch (e: unknown) {
    toast.error((e as { response?: { data?: { message?: string } } })?.response?.data?.message ?? t('common.errorTitle'))
  }
}

onMounted(load)
</script>

<template>
  <ProjectShellLayout>
    <div class="space-y-5">
      <RouterLink :to="`/w/${workspaceId}/projects/${projectId}/tasks`" class="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground">
        <ArrowLeft class="size-4" />
        {{ t('tasks.backToBoard') }}
      </RouterLink>

      <div>
        <h2 class="text-lg font-semibold">{{ t('tasks.workflowTitle') }}</h2>
        <p class="text-sm text-muted-foreground">{{ t('tasks.workflowDesc') }}</p>
      </div>

      <PermissionGate permission="tasks.manage">
        <Card class="p-4">
          <form class="flex flex-col gap-2 sm:flex-row" @submit.prevent="addStatus">
            <Input v-model="newName" :placeholder="t('tasks.newStatusPlaceholder')" :aria-label="t('tasks.newStatusPlaceholder')" required />
            <select v-model="newCategory" :aria-label="t('tasks.fields.category')" class="h-10 rounded-md border border-border bg-background px-3 text-sm">
              <option value="not_started">{{ t('tasks.category.not_started') }}</option>
              <option value="active">{{ t('tasks.category.active') }}</option>
              <option value="review">{{ t('tasks.category.review') }}</option>
              <option value="completed">{{ t('tasks.category.completed') }}</option>
              <option value="cancelled">{{ t('tasks.category.cancelled') }}</option>
            </select>
            <Button type="submit">
              <Plus class="size-4" />
              {{ t('tasks.addStatus') }}
            </Button>
          </form>
        </Card>
      </PermissionGate>

      <LoadingState v-if="loading" />
      <Card v-else-if="workflow" class="divide-y divide-border">
        <div v-for="status in workflow.statuses" :key="status.id" class="flex items-center justify-between px-4 py-3 text-sm">
          <div class="flex items-center gap-2">
            <span class="font-medium text-foreground">{{ status.name }}</span>
            <Badge variant="outline">{{ t(`tasks.category.${status.category}`) }}</Badge>
          </div>
          <span class="text-xs text-muted-foreground">{{ status.active_tasks_count ?? 0 }} {{ t('tasks.tasksCountLabel') }}</span>
        </div>
      </Card>
    </div>
  </ProjectShellLayout>
</template>
