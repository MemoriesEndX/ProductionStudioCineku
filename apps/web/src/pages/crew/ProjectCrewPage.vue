<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Crown, Plus, Users } from 'lucide-vue-next'
import Button from '@/components/ui/Button.vue'
import Badge from '@/components/ui/Badge.vue'
import Card from '@/components/ui/Card.vue'
import Input from '@/components/ui/Input.vue'
import Alert from '@/components/ui/Alert.vue'
import Dialog from '@/components/ui/Dialog.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import PermissionGate from '@/components/common/PermissionGate.vue'
import ProjectShellLayout from '@/features/projects/components/ProjectShellLayout.vue'
import { crewApi } from '@/features/crew/services/crewApi'
import { useCrew } from '@/features/crew/stores/crew'
import { useToast } from '@/composables/useToast'
import { assignmentBadgeVariant, formatMoney, rateUnitLabelKey } from '@/features/crew/utils/crewHelpers'
import type { AssignmentStatus, CrewAssignment, CrewProfile } from '@/features/crew/types'

const route = useRoute()
const { t, locale } = useI18n()
const crewStore = useCrew()
const toast = useToast()

const workspaceId = computed(() => String(route.params.workspace))
const projectId = computed(() => String(route.params.project))

const assignments = ref<CrewAssignment[]>([])
const directory = ref<CrewProfile[]>([])
const loading = ref(true)
const dialogOpen = ref(false)
const formError = ref<string | null>(null)

const crewProfileId = ref('')
const departmentId = ref('')
const positionId = ref('')
const status = ref<AssignmentStatus>('proposed')
const isDeptHead = ref(false)
const startDate = ref('')
const endDate = ref('')
const overrideReason = ref('')

const filteredPositions = computed(() => {
  if (!departmentId.value) return crewStore.positions
  return crewStore.positions.filter((p) => p.department_id === departmentId.value)
})

const groupedByDepartment = computed(() => {
  const map = new Map<string, { name: string; items: CrewAssignment[] }>()
  for (const a of assignments.value) {
    const key = a.department_id
    const name = a.department?.name ?? t('crew.unknownDepartment')
    if (!map.has(key)) map.set(key, { name, items: [] })
    map.get(key)!.items.push(a)
  }
  return Array.from(map.entries()).map(([id, group]) => ({ id, ...group }))
})

watch(departmentId, () => {
  if (positionId.value && !filteredPositions.value.some((p) => p.id === positionId.value)) {
    positionId.value = ''
  }
})

async function load() {
  loading.value = true
  try {
    await crewStore.loadCatalog(workspaceId.value)
    const [roster, dir] = await Promise.all([
      crewApi.listProjectCrew(workspaceId.value, projectId.value),
      crewApi.list(workspaceId.value, { per_page: 50 }),
    ])
    assignments.value = roster
    directory.value = dir.data
  } finally {
    loading.value = false
  }
}

async function submitAssignment() {
  formError.value = null
  try {
    await crewApi.assignCrew(workspaceId.value, projectId.value, {
      crew_profile_id: crewProfileId.value,
      department_id: departmentId.value,
      crew_position_id: positionId.value,
      status: status.value,
      is_department_head: isDeptHead.value,
      start_date: startDate.value || null,
      end_date: endDate.value || null,
      override_reason: overrideReason.value.trim() || null,
    })
    dialogOpen.value = false
    overrideReason.value = ''
    isDeptHead.value = false
    toast.success(t('crew.toasts.assigned'))
    assignments.value = await crewApi.listProjectCrew(workspaceId.value, projectId.value)
  } catch (e: unknown) {
    formError.value = (e as { response?: { data?: { message?: string } } })?.response?.data?.message ?? t('common.errorTitle')
  }
}

async function transition(assignment: CrewAssignment, nextStatus: AssignmentStatus) {
  try {
    await crewApi.transitionAssignment(workspaceId.value, projectId.value, assignment.id, nextStatus)
    toast.success(t('crew.toasts.statusUpdated'))
    assignments.value = await crewApi.listProjectCrew(workspaceId.value, projectId.value)
  } catch (e: unknown) {
    toast.error((e as { response?: { data?: { message?: string } } })?.response?.data?.message ?? t('common.errorTitle'))
  }
}

onMounted(load)
</script>

<template>
  <ProjectShellLayout>
    <div class="space-y-5">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 class="text-lg font-semibold text-foreground">{{ t('crew.rosterTitle') }}</h2>
          <p class="text-sm text-muted-foreground">{{ t('crew.rosterDesc') }}</p>
        </div>
        <PermissionGate permission="crew.manage">
          <Button @click="dialogOpen = true">
            <Plus class="size-4" />
            {{ t('crew.assignAction') }}
          </Button>
        </PermissionGate>
      </div>

      <LoadingState v-if="loading" />
      <EmptyState
        v-else-if="assignments.length === 0"
        :icon="Users"
        :title="t('crew.emptyRosterTitle')"
        :description="t('crew.emptyRosterDesc')"
      />
      <div v-else class="space-y-4">
        <Card v-for="group in groupedByDepartment" :key="group.id" class="p-4 space-y-3">
          <h3 class="text-sm font-semibold uppercase tracking-wide text-muted-foreground">{{ group.name }}</h3>
          <div class="divide-y divide-border">
            <div v-for="a in group.items" :key="a.id" class="flex flex-wrap items-center justify-between gap-3 py-3">
              <div class="space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                  <span class="font-medium text-foreground">{{ a.crew_profile?.display_name }}</span>
                  <Badge v-if="a.is_department_head" variant="default" class="gap-1">
                    <Crown class="size-3" />
                    {{ t('crew.deptHeadBadge') }}
                  </Badge>
                  <Badge :variant="assignmentBadgeVariant(a.status)">
                    {{ t(`crew.assignmentStatus.${a.status}`) }}
                  </Badge>
                </div>
                <p class="text-xs text-muted-foreground">
                  {{ a.position?.name }}
                  <span v-if="a.start_date"> · {{ a.start_date }} → {{ a.end_date || '—' }}</span>
                  <span v-if="a.can_view_rates && a.negotiated_rate">
                    · {{ formatMoney(a.negotiated_rate, a.rate_currency || 'IDR', locale) }}
                    <span v-if="a.rate_unit">/{{ t(rateUnitLabelKey(a.rate_unit)) }}</span>
                  </span>
                </p>
              </div>
              <PermissionGate permission="crew.manage">
                <div class="flex gap-2">
                  <Button
                    v-if="['proposed', 'contacted', 'pending_confirmation'].includes(a.status)"
                    size="sm"
                    variant="outline"
                    @click="transition(a, 'confirmed')"
                  >
                    {{ t('crew.actions.confirm') }}
                  </Button>
                  <Button
                    v-if="a.status !== 'cancelled' && a.status !== 'completed'"
                    size="sm"
                    variant="ghost"
                    @click="transition(a, 'cancelled')"
                  >
                    {{ t('crew.actions.cancel') }}
                  </Button>
                </div>
              </PermissionGate>
            </div>
          </div>
        </Card>
      </div>
    </div>

    <Dialog v-model:open="dialogOpen" :title="t('crew.assignAction')" :description="t('crew.assignDesc')">
      <form class="space-y-4" @submit.prevent="submitAssignment">
        <Alert v-if="formError" variant="destructive">{{ formError }}</Alert>
        <div>
          <label for="assign-crew" class="mb-1 block text-sm font-medium">{{ t('crew.fields.displayName') }}</label>
          <select id="assign-crew" v-model="crewProfileId" required class="h-10 w-full rounded-md border border-border bg-background px-3 text-sm">
            <option value="">{{ t('crew.selectCrew') }}</option>
            <option v-for="c in directory" :key="c.id" :value="c.id">{{ c.display_name }}</option>
          </select>
        </div>
        <div class="grid gap-3 sm:grid-cols-2">
          <div>
            <label for="assign-dept" class="mb-1 block text-sm font-medium">{{ t('crew.fields.department') }}</label>
            <select id="assign-dept" v-model="departmentId" required class="h-10 w-full rounded-md border border-border bg-background px-3 text-sm">
              <option value="">{{ t('common.none') }}</option>
              <option v-for="d in crewStore.departments" :key="d.id" :value="d.id">{{ d.name }}</option>
            </select>
          </div>
          <div>
            <label for="assign-pos" class="mb-1 block text-sm font-medium">{{ t('crew.fields.position') }}</label>
            <select id="assign-pos" v-model="positionId" required class="h-10 w-full rounded-md border border-border bg-background px-3 text-sm">
              <option value="">{{ t('common.none') }}</option>
              <option v-for="p in filteredPositions" :key="p.id" :value="p.id">{{ p.name }}</option>
            </select>
          </div>
        </div>
        <div class="grid gap-3 sm:grid-cols-2">
          <div>
            <label for="assign-start" class="mb-1 block text-sm font-medium">{{ t('crew.fields.startDate') }}</label>
            <Input id="assign-start" v-model="startDate" type="date" />
          </div>
          <div>
            <label for="assign-end" class="mb-1 block text-sm font-medium">{{ t('crew.fields.endDate') }}</label>
            <Input id="assign-end" v-model="endDate" type="date" />
          </div>
        </div>
        <div class="grid gap-3 sm:grid-cols-2">
          <div>
            <label for="assign-status" class="mb-1 block text-sm font-medium">{{ t('crew.fields.status') }}</label>
            <select id="assign-status" v-model="status" class="h-10 w-full rounded-md border border-border bg-background px-3 text-sm">
              <option value="proposed">{{ t('crew.assignmentStatus.proposed') }}</option>
              <option value="contacted">{{ t('crew.assignmentStatus.contacted') }}</option>
              <option value="pending_confirmation">{{ t('crew.assignmentStatus.pending_confirmation') }}</option>
              <option value="confirmed">{{ t('crew.assignmentStatus.confirmed') }}</option>
            </select>
          </div>
          <label class="flex items-center gap-2 pt-6 text-sm">
            <input v-model="isDeptHead" type="checkbox" class="size-4 accent-primary" />
            {{ t('crew.deptHeadBadge') }}
          </label>
        </div>
        <div v-if="formError?.toLowerCase().includes('conflict')">
          <label for="assign-override" class="mb-1 block text-sm font-medium">{{ t('crew.fields.overrideReason') }}</label>
          <Input id="assign-override" v-model="overrideReason" />
        </div>
        <div class="flex justify-end gap-2">
          <Button variant="outline" type="button" @click="dialogOpen = false">{{ t('common.cancel') }}</Button>
          <Button type="submit">{{ t('crew.assignAction') }}</Button>
        </div>
      </form>
    </Dialog>
  </ProjectShellLayout>
</template>
