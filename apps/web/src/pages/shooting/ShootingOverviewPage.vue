<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Clapperboard, Plus } from 'lucide-vue-next'
import ProjectShellLayout from '@/features/projects/components/ProjectShellLayout.vue'
import Card from '@/components/ui/Card.vue'
import Badge from '@/components/ui/Badge.vue'
import Button from '@/components/ui/Button.vue'
import Input from '@/components/ui/Input.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import {
  shootingApi,
  type ShootingDaySummary,
  type ShootingProgress,
  type ShootingUnit,
} from '@/features/shooting/services/shootingApi'
import { shootingDayVariant } from '@/features/shooting/utils/shootingHelpers'
import { formatDurationSeconds } from '@/features/preproduction/utils/preproductionHelpers'
import { useWorkspace } from '@/stores/workspace'

const route = useRoute()
const { t } = useI18n()
const studio = useWorkspace()

const wsId = computed(() => String(route.params.workspace))
const projectId = computed(() => String(route.params.project))
const canManage = computed(() => studio.current?.permissions.includes('shooting.manage') ?? false)

const loading = ref(true)
const progress = ref<ShootingProgress | null>(null)
const units = ref<ShootingUnit[]>([])
const days = ref<ShootingDaySummary[]>([])

const selectedUnitId = ref('')
const newDate = ref(new Date().toISOString().slice(0, 10))
const creating = ref(false)

async function load() {
  loading.value = true
  try {
    const [p, u, d] = await Promise.all([
      shootingApi.progress(wsId.value, projectId.value),
      shootingApi.units(wsId.value, projectId.value),
      shootingApi.days(wsId.value, projectId.value),
    ])
    progress.value = p
    units.value = u
    if (!selectedUnitId.value && u.length) selectedUnitId.value = u[0].id
    days.value = d
  } finally {
    loading.value = false
  }
}

onMounted(load)
watch([wsId, projectId], load)

async function addDay() {
  if (!selectedUnitId.value || !newDate.value) return
  creating.value = true
  try {
    await shootingApi.createDay(wsId.value, projectId.value, {
      shooting_unit_id: selectedUnitId.value,
      shooting_date: newDate.value,
    })
    await load()
  } finally {
    creating.value = false
  }
}
</script>

<template>
  <ProjectShellLayout>
    <div class="space-y-6">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h2 class="font-display text-xl font-semibold text-foreground">{{ t('shooting.overview.title') }}</h2>
          <p class="text-sm text-muted-foreground">{{ t('shooting.overview.subtitle') }}</p>
        </div>

        <div v-if="canManage && units.length > 0" class="flex flex-wrap gap-2">
          <select v-model="selectedUnitId" aria-label="Shooting unit" class="h-10 rounded-md border border-border bg-background px-3 text-sm text-foreground">
            <option v-for="u in units" :key="u.id" :value="u.id">{{ u.name }}</option>
          </select>
          <Input v-model="newDate" type="date" aria-label="Shooting date" class="w-40" />
          <Button variant="primary" :loading="creating" @click="addDay">
            <Plus class="h-4 w-4" aria-hidden="true" />
            <span>{{ t('shooting.overview.addDay') }}</span>
          </Button>
        </div>
      </div>

      <LoadingState v-if="loading && !progress" :label="t('common.loading')" />

      <template v-else-if="progress">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <Card class="p-4">
            <p class="text-xs text-muted-foreground">{{ t('shooting.kpi.days') }}</p>
            <p class="mt-1 font-mono text-lg font-semibold text-foreground">{{ progress.shooting_days_wrapped }} / {{ progress.shooting_days_total }}</p>
          </Card>
          <Card class="p-4">
            <p class="text-xs text-muted-foreground">{{ t('shooting.kpi.shots') }}</p>
            <p class="mt-1 font-mono text-lg font-semibold text-foreground">
              {{ progress.unique_shots_completed }} / {{ progress.planned_shots }}
              <span v-if="progress.shot_completion_percent !== null" class="text-xs text-muted-foreground">({{ progress.shot_completion_percent }}%)</span>
            </p>
          </Card>
          <Card class="p-4">
            <p class="text-xs text-muted-foreground">{{ t('shooting.kpi.takes') }}</p>
            <p class="mt-1 font-mono text-lg font-semibold text-foreground">{{ progress.good_takes }} OK / {{ progress.total_takes }}</p>
          </Card>
          <Card class="p-4">
            <p class="text-xs text-muted-foreground">{{ t('shooting.kpi.footage') }}</p>
            <p class="mt-1 font-mono text-lg font-semibold text-foreground">{{ formatDurationSeconds(progress.recorded_footage_seconds) }}</p>
          </Card>
        </div>

        <Card v-if="days.length === 0" class="p-8 text-center text-sm text-muted-foreground">
          <Clapperboard class="mx-auto mb-2 h-6 w-6 opacity-60" aria-hidden="true" />
          {{ t('shooting.overview.empty') }}
        </Card>

        <div v-else class="grid gap-3 md:grid-cols-2">
          <RouterLink
            v-for="d in days"
            :key="d.id"
            :to="`/w/${wsId}/projects/${projectId}/shooting/days/${d.id}`"
            class="block"
          >
            <Card class="space-y-2 p-4 transition-colors hover:border-primary">
              <div class="flex items-center justify-between gap-2">
                <span class="font-display text-base font-semibold text-foreground">Day {{ d.day_number }} — {{ d.unit?.name }}</span>
                <Badge :variant="shootingDayVariant(d.status)">{{ d.status }}</Badge>
              </div>
              <p class="font-mono text-xs text-muted-foreground">{{ d.shooting_date?.slice(0, 10) }} · {{ d.timezone }}</p>
              <p class="font-mono text-xs text-muted-foreground">
                {{ d.strips_count || 0 }} strips · {{ d.executions_count || 0 }} exec · {{ d.issues_count || 0 }} issues
              </p>
            </Card>
          </RouterLink>
        </div>
      </template>
    </div>
  </ProjectShellLayout>
</template>
