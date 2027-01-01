<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Plus, Archive, RotateCcw } from 'lucide-vue-next'
import Button from '@/components/ui/Button.vue'
import Badge from '@/components/ui/Badge.vue'
import Input from '@/components/ui/Input.vue'
import Card from '@/components/ui/Card.vue'
import PageContainer from '@/components/common/PageContainer.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import PermissionGate from '@/components/common/PermissionGate.vue'
import { crewApi } from '@/features/crew/services/crewApi'
import { useToast } from '@/composables/useToast'
import type { CrewPosition, Department } from '@/features/crew/types'

const route = useRoute()
const { t } = useI18n()
const toast = useToast()

const workspaceId = computed(() => String(route.params.workspace))
const departments = ref<Department[]>([])
const positions = ref<CrewPosition[]>([])
const loading = ref(true)

const newDeptName = ref('')
const newPosDeptId = ref('')
const newPosName = ref('')

async function load() {
  loading.value = true
  try {
    const [d, p] = await Promise.all([
      crewApi.listDepartments(workspaceId.value, true),
      crewApi.listPositions(workspaceId.value, undefined, true),
    ])
    departments.value = d
    positions.value = p
    if (!newPosDeptId.value && d.length > 0) {
      newPosDeptId.value = d.find((x) => !x.archived_at)?.id ?? ''
    }
  } finally {
    loading.value = false
  }
}

async function addDepartment() {
  if (!newDeptName.value.trim()) return
  try {
    await crewApi.createDepartment(workspaceId.value, { name: newDeptName.value.trim() })
    newDeptName.value = ''
    toast.success(t('crew.toasts.departmentCreated'))
    await load()
  } catch (e: unknown) {
    toast.error((e as { response?: { data?: { message?: string } } })?.response?.data?.message ?? t('common.errorTitle'))
  }
}

async function toggleDepartmentArchive(dept: Department) {
  if (dept.archived_at) {
    await crewApi.restoreDepartment(workspaceId.value, dept.id)
  } else {
    await crewApi.archiveDepartment(workspaceId.value, dept.id)
  }
  await load()
}

async function addPosition() {
  if (!newPosDeptId.value || !newPosName.value.trim()) return
  try {
    await crewApi.createPosition(workspaceId.value, { department_id: newPosDeptId.value, name: newPosName.value.trim() })
    newPosName.value = ''
    toast.success(t('crew.toasts.positionCreated'))
    await load()
  } catch (e: unknown) {
    toast.error((e as { response?: { data?: { message?: string } } })?.response?.data?.message ?? t('common.errorTitle'))
  }
}

function positionsForDept(deptId: string) {
  return positions.value.filter((p) => p.department_id === deptId)
}

onMounted(load)
</script>

<template>
  <PageContainer>
    <PageHeader :eyebrow="t('nav.crew')" :title="t('crew.departmentsTitle')" :description="t('crew.departmentsDesc')" />

    <PermissionGate permission="crew.manage">
      <div class="grid gap-4 lg:grid-cols-2">
        <Card class="p-4">
          <form class="flex gap-2" @submit.prevent="addDepartment">
            <Input v-model="newDeptName" :placeholder="t('crew.newDepartmentPlaceholder')" :aria-label="t('crew.newDepartmentPlaceholder')" required />
            <Button type="submit">
              <Plus class="size-4" />
              {{ t('crew.addDepartment') }}
            </Button>
          </form>
        </Card>
        <Card class="p-4">
          <form class="flex flex-col gap-2 sm:flex-row" @submit.prevent="addPosition">
            <select v-model="newPosDeptId" :aria-label="t('crew.fields.department')" class="h-10 rounded-md border border-border bg-background px-3 text-sm">
              <option v-for="d in departments.filter((x) => !x.archived_at)" :key="d.id" :value="d.id">{{ d.name }}</option>
            </select>
            <Input v-model="newPosName" :placeholder="t('crew.newPositionPlaceholder')" :aria-label="t('crew.newPositionPlaceholder')" required />
            <Button type="submit">
              <Plus class="size-4" />
              {{ t('crew.addPosition') }}
            </Button>
          </form>
        </Card>
      </div>
    </PermissionGate>

    <LoadingState v-if="loading" />
    <div v-else class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
      <Card v-for="dept in departments" :key="dept.id" class="p-4 space-y-3">
        <div class="flex items-start justify-between gap-2">
          <div>
            <h3 class="font-semibold text-foreground">{{ dept.name }}</h3>
            <p class="text-xs text-muted-foreground">
              {{ positionsForDept(dept.id).length }} {{ t('crew.positionsCountLabel') }}
            </p>
          </div>
          <div class="flex items-center gap-1">
            <Badge v-if="dept.archived_at" variant="destructive">{{ t('crew.archivedBadge') }}</Badge>
            <PermissionGate permission="crew.manage">
              <Button variant="ghost" size="sm" :aria-label="dept.archived_at ? t('crew.actions.restore') : t('crew.actions.archive')" @click="toggleDepartmentArchive(dept)">
                <RotateCcw v-if="dept.archived_at" class="size-4" />
                <Archive v-else class="size-4" />
              </Button>
            </PermissionGate>
          </div>
        </div>
        <div class="flex flex-wrap gap-1.5">
          <Badge v-for="pos in positionsForDept(dept.id)" :key="pos.id" :variant="pos.archived_at ? 'outline' : 'default'">
            {{ pos.name }}
          </Badge>
        </div>
      </Card>
    </div>
  </PageContainer>
</template>
