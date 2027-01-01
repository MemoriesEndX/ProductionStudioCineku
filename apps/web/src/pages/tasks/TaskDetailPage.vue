<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute, RouterLink } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { ArrowLeft, Archive, RotateCcw, Plus, Trash2 } from 'lucide-vue-next'
import Button from '@/components/ui/Button.vue'
import Badge from '@/components/ui/Badge.vue'
import Card from '@/components/ui/Card.vue'
import Input from '@/components/ui/Input.vue'
import Textarea from '@/components/ui/Textarea.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import ErrorState from '@/components/common/ErrorState.vue'
import PermissionGate from '@/components/common/PermissionGate.vue'
import ProjectShellLayout from '@/features/projects/components/ProjectShellLayout.vue'
import { taskApi } from '@/features/tasks/services/taskApi'
import { useToast } from '@/composables/useToast'
import { priorityBadgeVariant, progressPercent } from '@/features/tasks/utils/taskHelpers'
import type { TaskItem } from '@/features/tasks/types'

const route = useRoute()
const { t } = useI18n()
const toast = useToast()

const workspaceId = computed(() => String(route.params.workspace))
const projectId = computed(() => String(route.params.project))
const taskId = computed(() => String(route.params.task))

const task = ref<TaskItem | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)
const checklistTitle = ref('')
const commentBody = ref('')
const subtaskTitle = ref('')

const checkPct = computed(() => {
  const items = task.value?.checklist_items ?? []
  return progressPercent(items.filter((i) => i.is_completed).length, items.length)
})

async function load() {
  loading.value = true
  error.value = null
  try {
    task.value = await taskApi.get(workspaceId.value, projectId.value, taskId.value)
  } catch (e: unknown) {
    error.value = (e as { response?: { data?: { message?: string } } })?.response?.data?.message ?? t('common.errorTitle')
  } finally {
    loading.value = false
  }
}

async function addChecklistItem() {
  if (!checklistTitle.value.trim()) return
  await taskApi.addChecklist(workspaceId.value, projectId.value, taskId.value, checklistTitle.value.trim())
  checklistTitle.value = ''
  await load()
}

async function toggleItem(id: string, done: boolean) {
  await taskApi.toggleChecklist(workspaceId.value, projectId.value, taskId.value, id, done)
  await load()
}

async function removeItem(id: string) {
  await taskApi.deleteChecklist(workspaceId.value, projectId.value, taskId.value, id)
  await load()
}

async function addSubtask() {
  if (!subtaskTitle.value.trim()) return
  await taskApi.create(workspaceId.value, projectId.value, {
    title: subtaskTitle.value.trim(),
    parent_task_id: taskId.value,
  })
  subtaskTitle.value = ''
  await load()
}

async function submitComment() {
  if (!commentBody.value.trim()) return
  await taskApi.addComment(workspaceId.value, projectId.value, taskId.value, commentBody.value.trim())
  commentBody.value = ''
  toast.success(t('tasks.toasts.commentAdded'))
  await load()
}

async function toggleArchive() {
  if (!task.value) return
  if (task.value.archived_at) {
    await taskApi.restore(workspaceId.value, projectId.value, task.value.id)
    toast.success(t('tasks.toasts.restored'))
  } else {
    await taskApi.archive(workspaceId.value, projectId.value, task.value.id)
    toast.success(t('tasks.toasts.archived'))
  }
  await load()
}

onMounted(load)
</script>

<template>
  <ProjectShellLayout>
    <div class="mb-3">
      <RouterLink :to="`/w/${workspaceId}/projects/${projectId}/tasks`" class="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground">
        <ArrowLeft class="size-4" />
        {{ t('tasks.backToBoard') }}
      </RouterLink>
    </div>

    <LoadingState v-if="loading" />
    <ErrorState v-else-if="error" :description="error" @retry="load" />
    <div v-else-if="task" class="space-y-6">
      <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
          <div class="flex flex-wrap items-center gap-2">
            <span class="font-mono text-sm text-muted-foreground">{{ task.task_code }}</span>
            <Badge variant="outline">{{ task.status?.name }}</Badge>
            <Badge :variant="priorityBadgeVariant(task.priority)">{{ t(`tasks.priority.${task.priority}`) }}</Badge>
            <Badge v-if="task.is_blocked" variant="destructive">{{ t('tasks.blockedBadge') }}</Badge>
            <Badge v-if="task.archived_at" variant="destructive">{{ t('tasks.archivedBadge') }}</Badge>
          </div>
          <h1 class="mt-2 text-2xl font-semibold text-foreground">{{ task.title }}</h1>
          <p v-if="task.description" class="mt-2 whitespace-pre-line text-sm text-muted-foreground">{{ task.description }}</p>
        </div>
        <PermissionGate permission="tasks.manage">
          <Button variant="outline" size="sm" @click="toggleArchive">
            <RotateCcw v-if="task.archived_at" class="size-4" />
            <Archive v-else class="size-4" />
            {{ task.archived_at ? t('tasks.actions.restore') : t('tasks.actions.archive') }}
          </Button>
        </PermissionGate>
      </div>

      <div class="grid gap-6 lg:grid-cols-2">
        <Card class="p-5 space-y-3">
          <div class="flex items-center justify-between">
            <h2 class="text-base font-semibold">{{ t('tasks.checklistTitle') }}</h2>
            <span v-if="task.checklist_items?.length" class="text-xs text-muted-foreground">{{ checkPct }}%</span>
          </div>
          <PermissionGate permission="tasks.manage">
            <form class="flex gap-2" @submit.prevent="addChecklistItem">
              <Input v-model="checklistTitle" :placeholder="t('tasks.checklistPlaceholder')" :aria-label="t('tasks.checklistPlaceholder')" />
              <Button type="submit" size="sm"><Plus class="size-4" /></Button>
            </form>
          </PermissionGate>
          <ul class="divide-y divide-border text-sm">
            <li v-for="item in task.checklist_items" :key="item.id" class="flex items-center justify-between gap-2 py-2">
              <label class="flex items-center gap-2">
                <input type="checkbox" :checked="item.is_completed" class="size-4 accent-primary" @change="toggleItem(item.id, ($event.target as HTMLInputElement).checked)" />
                <span :class="item.is_completed ? 'line-through text-muted-foreground' : 'text-foreground'">{{ item.title }}</span>
              </label>
              <PermissionGate permission="tasks.manage">
                <Button variant="ghost" size="sm" :aria-label="t('common.delete')" @click="removeItem(item.id)">
                  <Trash2 class="size-3.5 text-destructive" />
                </Button>
              </PermissionGate>
            </li>
          </ul>
        </Card>

        <Card class="p-5 space-y-3">
          <h2 class="text-base font-semibold">{{ t('tasks.subtasksTitle') }}</h2>
          <PermissionGate v-if="!task.parent_task_id" permission="tasks.manage">
            <form class="flex gap-2" @submit.prevent="addSubtask">
              <Input v-model="subtaskTitle" :placeholder="t('tasks.subtaskPlaceholder')" :aria-label="t('tasks.subtaskPlaceholder')" />
              <Button type="submit" size="sm"><Plus class="size-4" /></Button>
            </form>
          </PermissionGate>
          <ul v-if="task.subtasks?.length" class="divide-y divide-border text-sm">
            <li v-for="sub in task.subtasks" :key="sub.id" class="flex items-center justify-between py-2">
              <RouterLink :to="`/w/${workspaceId}/projects/${projectId}/tasks/${sub.id}`" class="hover:text-primary-text">
                <span class="font-mono text-xs text-muted-foreground mr-2">{{ sub.task_code }}</span>
                {{ sub.title }}
              </RouterLink>
              <Badge variant="outline">{{ sub.status?.name }}</Badge>
            </li>
          </ul>
          <p v-else class="text-sm text-muted-foreground">{{ t('tasks.noSubtasks') }}</p>
        </Card>

        <Card class="p-5 space-y-3 lg:col-span-2">
          <h2 class="text-base font-semibold">{{ t('tasks.commentsTitle') }}</h2>
          <form class="space-y-2" @submit.prevent="submitComment">
            <Textarea v-model="commentBody" :rows="2" :placeholder="t('tasks.commentPlaceholder')" :aria-label="t('tasks.commentPlaceholder')" />
            <Button type="submit" size="sm">{{ t('tasks.addComment') }}</Button>
          </form>
          <ul v-if="task.comments?.length" class="divide-y divide-border text-sm">
            <li v-for="cm in task.comments" :key="cm.id" class="py-3">
              <div class="flex items-center justify-between text-xs text-muted-foreground">
                <span class="font-medium text-foreground">{{ cm.author?.name || 'User' }}</span>
                <span>{{ cm.created_at }}</span>
              </div>
              <p class="mt-1 whitespace-pre-line text-foreground">{{ cm.body }}</p>
            </li>
          </ul>
        </Card>
      </div>
    </div>
  </ProjectShellLayout>
</template>
