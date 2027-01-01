<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, RouterLink } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { AlertCircle, CheckSquare, Columns3, List, Plus, Search, Settings2 } from 'lucide-vue-next'
import Button from '@/components/ui/Button.vue'
import Badge from '@/components/ui/Badge.vue'
import Card from '@/components/ui/Card.vue'
import Input from '@/components/ui/Input.vue'
import Alert from '@/components/ui/Alert.vue'
import Dialog from '@/components/ui/Dialog.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import ErrorState from '@/components/common/ErrorState.vue'
import PermissionGate from '@/components/common/PermissionGate.vue'
import ProjectShellLayout from '@/features/projects/components/ProjectShellLayout.vue'
import { taskApi } from '@/features/tasks/services/taskApi'
import { useToast } from '@/composables/useToast'
import { priorityBadgeVariant } from '@/features/tasks/utils/taskHelpers'
import type { BoardColumn, TaskItem, TaskPriority } from '@/features/tasks/types'

const route = useRoute()
const { t } = useI18n()
const toast = useToast()

const workspaceId = computed(() => String(route.params.workspace))
const projectId = computed(() => String(route.params.project))

const columns = ref<BoardColumn[]>([])
const loading = ref(true)
const error = ref<string | null>(null)
const viewMode = ref<'board' | 'list'>('board')
const search = ref('')
const priorityFilter = ref('')

const createOpen = ref(false)
const createStatusId = ref('')
const newTitle = ref('')
const newPriority = ref<TaskPriority>('medium')
const newDueDate = ref('')
const createError = ref<string | null>(null)

const draggedTask = ref<TaskItem | null>(null)
const dragOverColumnId = ref<string | null>(null)

const flatTasks = computed(() => columns.value.flatMap((c) => c.tasks))

async function loadBoard() {
  loading.value = true
  error.value = null
  try {
    const res = await taskApi.board(workspaceId.value, projectId.value, {
      search: search.value || undefined,
      priority: priorityFilter.value || undefined,
    })
    columns.value = res.columns
    if (!createStatusId.value && res.columns.length > 0) {
      createStatusId.value = res.columns[0]!.id
    }
  } catch (e: unknown) {
    error.value = (e as { response?: { data?: { message?: string } } })?.response?.data?.message ?? t('common.errorTitle')
  } finally {
    loading.value = false
  }
}

let timer: ReturnType<typeof setTimeout> | null = null
watch(search, () => {
  if (timer) clearTimeout(timer)
  timer = setTimeout(() => void loadBoard(), 250)
})
watch(priorityFilter, () => void loadBoard())

function openQuickCreate(statusId?: string) {
  createError.value = null
  newTitle.value = ''
  newPriority.value = 'medium'
  newDueDate.value = ''
  createStatusId.value = statusId || columns.value[0]?.id || ''
  createOpen.value = true
}

async function submitCreate() {
  if (!newTitle.value.trim()) return
  createError.value = null
  try {
    await taskApi.create(
      workspaceId.value,
      projectId.value,
      {
        title: newTitle.value.trim(),
        status_id: createStatusId.value || undefined,
        priority: newPriority.value,
        due_date: newDueDate.value || null,
      },
      crypto.randomUUID(),
    )
    createOpen.value = false
    toast.success(t('tasks.toasts.created'))
    await loadBoard()
  } catch (e: unknown) {
    createError.value = (e as { response?: { data?: { message?: string } } })?.response?.data?.message ?? t('common.errorTitle')
  }
}

async function moveTaskTo(task: TaskItem, targetStatusId: string) {
  if (task.status_id === targetStatusId) return
  try {
    await taskApi.move(workspaceId.value, projectId.value, task.id, {
      target_status_id: targetStatusId,
      expected_version: task.version,
    })
    toast.success(t('tasks.toasts.moved'))
    await loadBoard()
  } catch (e: unknown) {
    toast.error((e as { response?: { data?: { message?: string } } })?.response?.data?.message ?? t('common.errorTitle'))
    await loadBoard()
  }
}

function onDragStart(task: TaskItem) {
  draggedTask.value = task
}

function onDragEnd() {
  draggedTask.value = null
  dragOverColumnId.value = null
}

async function onDropColumn(colId: string) {
  dragOverColumnId.value = null
  if (!draggedTask.value) return
  const task = draggedTask.value
  draggedTask.value = null
  await moveTaskTo(task, colId)
}

onMounted(loadBoard)
</script>

<template>
  <ProjectShellLayout>
    <div class="space-y-4">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
          <div class="relative">
            <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
            <Input v-model="search" :placeholder="t('tasks.searchPlaceholder')" :aria-label="t('tasks.searchPlaceholder')" class="w-56 pl-9" />
          </div>
          <select v-model="priorityFilter" :aria-label="t('tasks.fields.priority')" class="h-10 rounded-md border border-border bg-background px-3 text-sm">
            <option value="">{{ t('tasks.filters.allPriorities') }}</option>
            <option value="urgent">{{ t('tasks.priority.urgent') }}</option>
            <option value="high">{{ t('tasks.priority.high') }}</option>
            <option value="medium">{{ t('tasks.priority.medium') }}</option>
            <option value="low">{{ t('tasks.priority.low') }}</option>
            <option value="none">{{ t('tasks.priority.none') }}</option>
          </select>
          <div class="inline-flex rounded-md border border-border p-0.5" role="group" :aria-label="t('tasks.viewToggle')">
            <Button size="sm" :variant="viewMode === 'board' ? 'primary' : 'ghost'" :aria-label="t('tasks.boardView')" @click="viewMode = 'board'">
              <Columns3 class="size-4" />
            </Button>
            <Button size="sm" :variant="viewMode === 'list' ? 'primary' : 'ghost'" :aria-label="t('tasks.listView')" @click="viewMode = 'list'">
              <List class="size-4" />
            </Button>
          </div>
        </div>
        <div class="flex items-center gap-2">
          <RouterLink :to="`/w/${workspaceId}/projects/${projectId}/settings/workflow`">
            <Button variant="outline" size="sm">
              <Settings2 class="size-4" />
              {{ t('tasks.workflowTitle') }}
            </Button>
          </RouterLink>
          <PermissionGate permission="tasks.manage">
            <Button size="sm" @click="openQuickCreate()">
              <Plus class="size-4" />
              {{ t('tasks.createAction') }}
            </Button>
          </PermissionGate>
        </div>
      </div>

      <LoadingState v-if="loading" />
      <ErrorState v-else-if="error" :description="error" @retry="loadBoard" />

      <div v-else-if="viewMode === 'board'" class="flex gap-4 overflow-x-auto pb-4" data-testid="kanban-board">
        <section
          v-for="col in columns"
          :key="col.id"
          :aria-label="col.name"
          class="flex w-72 shrink-0 flex-col rounded-xl border bg-surface/60 p-3 transition-colors"
          :class="dragOverColumnId === col.id ? 'border-primary bg-primary/5' : 'border-border'"
          @dragover.prevent="dragOverColumnId = col.id"
          @dragleave="dragOverColumnId = null"
          @drop.prevent="onDropColumn(col.id)"
        >
          <div class="mb-3 flex items-center justify-between gap-2">
            <div class="flex items-center gap-2">
              <h3 class="text-sm font-semibold text-foreground">{{ col.name }}</h3>
              <Badge variant="outline">{{ col.total_count }}</Badge>
            </div>
            <PermissionGate permission="tasks.manage">
              <Button variant="ghost" size="sm" :aria-label="`${t('tasks.createAction')} (${col.name})`" @click="openQuickCreate(col.id)">
                <Plus class="size-4" />
              </Button>
            </PermissionGate>
          </div>

          <div class="flex flex-1 flex-col gap-2.5">
            <article
              v-for="task in col.tasks"
              :key="task.id"
              draggable="true"
              class="rounded-lg border border-border bg-card p-3 shadow-xs transition-colors hover:border-primary/50"
              @dragstart="onDragStart(task)"
              @dragend="onDragEnd"
            >
              <div class="flex items-center justify-between gap-2 text-xs text-muted-foreground">
                <span class="font-mono">{{ task.task_code }}</span>
                <Badge :variant="priorityBadgeVariant(task.priority)">{{ t(`tasks.priority.${task.priority}`) }}</Badge>
              </div>
              <RouterLink
                :to="`/w/${workspaceId}/projects/${projectId}/tasks/${task.id}`"
                class="mt-1.5 block text-sm font-medium text-foreground hover:text-primary-text"
              >
                {{ task.title }}
              </RouterLink>
              <div class="mt-2.5 flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground">
                <Badge v-if="task.is_blocked" variant="destructive" class="gap-1">
                  <AlertCircle class="size-3" />
                  {{ t('tasks.blockedBadge') }}
                </Badge>
                <Badge v-if="task.is_overdue" variant="warning">{{ t('tasks.overdueBadge') }}</Badge>
                <span v-if="task.checklist_count" class="inline-flex items-center gap-1">
                  <CheckSquare class="size-3" />
                  {{ task.completed_checklist_count ?? 0 }}/{{ task.checklist_count }}
                </span>
                <span v-if="task.due_date">{{ task.due_date }}</span>
              </div>
              <PermissionGate permission="tasks.manage">
                <div class="mt-2.5 border-t border-border pt-2">
                  <select
                    :value="task.status_id"
                    :aria-label="`${t('tasks.moveTo')} ${task.task_code}`"
                    class="h-7 w-full rounded border border-border bg-background px-2 text-xs text-foreground"
                    @change="moveTaskTo(task, ($event.target as HTMLSelectElement).value)"
                  >
                    <option v-for="opt in columns" :key="opt.id" :value="opt.id">{{ opt.name }}</option>
                  </select>
                </div>
              </PermissionGate>
            </article>
            <p v-if="col.tasks.length === 0" class="py-6 text-center text-xs text-muted-foreground">
              {{ t('tasks.emptyColumn') }}
            </p>
          </div>
        </section>
      </div>

      <Card v-else class="overflow-x-auto">
        <table class="w-full min-w-[640px] text-left text-sm">
          <thead class="border-b border-border text-xs uppercase text-muted-foreground">
            <tr>
              <th class="px-4 py-3 font-medium">{{ t('tasks.fields.code') }}</th>
              <th class="px-4 py-3 font-medium">{{ t('tasks.fields.title') }}</th>
              <th class="px-4 py-3 font-medium">{{ t('tasks.fields.status') }}</th>
              <th class="px-4 py-3 font-medium">{{ t('tasks.fields.priority') }}</th>
              <th class="px-4 py-3 font-medium">{{ t('tasks.fields.dueDate') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-border">
            <tr v-for="task in flatTasks" :key="task.id" class="hover:bg-muted/30">
              <td class="px-4 py-3 font-mono text-xs text-muted-foreground">{{ task.task_code }}</td>
              <td class="px-4 py-3">
                <RouterLink :to="`/w/${workspaceId}/projects/${projectId}/tasks/${task.id}`" class="font-medium text-foreground hover:text-primary-text">
                  {{ task.title }}
                </RouterLink>
              </td>
              <td class="px-4 py-3"><Badge variant="outline">{{ task.status?.name }}</Badge></td>
              <td class="px-4 py-3"><Badge :variant="priorityBadgeVariant(task.priority)">{{ t(`tasks.priority.${task.priority}`) }}</Badge></td>
              <td class="px-4 py-3 text-muted-foreground">{{ task.due_date || '—' }}</td>
            </tr>
          </tbody>
        </table>
      </Card>
    </div>

    <Dialog v-model:open="createOpen" :title="t('tasks.createAction')" :description="t('tasks.createDesc')">
      <form class="space-y-4" @submit.prevent="submitCreate">
        <Alert v-if="createError" variant="destructive">{{ createError }}</Alert>
        <div>
          <label for="task-title" class="mb-1 block text-sm font-medium">{{ t('tasks.fields.title') }}</label>
          <Input id="task-title" v-model="newTitle" required />
        </div>
        <div class="grid gap-3 sm:grid-cols-2">
          <div>
            <label for="task-status" class="mb-1 block text-sm font-medium">{{ t('tasks.fields.status') }}</label>
            <select id="task-status" v-model="createStatusId" class="h-10 w-full rounded-md border border-border bg-background px-3 text-sm">
              <option v-for="col in columns" :key="col.id" :value="col.id">{{ col.name }}</option>
            </select>
          </div>
          <div>
            <label for="task-priority" class="mb-1 block text-sm font-medium">{{ t('tasks.fields.priority') }}</label>
            <select id="task-priority" v-model="newPriority" class="h-10 w-full rounded-md border border-border bg-background px-3 text-sm">
              <option value="none">{{ t('tasks.priority.none') }}</option>
              <option value="low">{{ t('tasks.priority.low') }}</option>
              <option value="medium">{{ t('tasks.priority.medium') }}</option>
              <option value="high">{{ t('tasks.priority.high') }}</option>
              <option value="urgent">{{ t('tasks.priority.urgent') }}</option>
            </select>
          </div>
        </div>
        <div>
          <label for="task-due" class="mb-1 block text-sm font-medium">{{ t('tasks.fields.dueDate') }}</label>
          <Input id="task-due" v-model="newDueDate" type="date" />
        </div>
        <div class="flex justify-end gap-2">
          <Button variant="outline" type="button" @click="createOpen = false">{{ t('common.cancel') }}</Button>
          <Button type="submit">{{ t('tasks.createAction') }}</Button>
        </div>
      </form>
    </Dialog>
  </ProjectShellLayout>
</template>
