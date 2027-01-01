<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Camera, Check, Plus } from 'lucide-vue-next'
import ProjectShellLayout from '@/features/projects/components/ProjectShellLayout.vue'
import Card from '@/components/ui/Card.vue'
import Badge from '@/components/ui/Badge.vue'
import Button from '@/components/ui/Button.vue'
import Input from '@/components/ui/Input.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import { preproductionApi, type SceneItem, type ShotItem } from '@/features/preproduction/services/preproductionApi'
import { formatDurationSeconds, shotStatusVariant } from '@/features/preproduction/utils/preproductionHelpers'
import { useWorkspace } from '@/stores/workspace'

const route = useRoute()
const { t } = useI18n()
const studio = useWorkspace()

const wsId = computed(() => String(route.params.workspace))
const projectId = computed(() => String(route.params.project))
const canManage = computed(() => studio.current?.permissions.includes('scripts.manage') ?? false)

const loading = ref(true)
const scenes = ref<SceneItem[]>([])
const shots = ref<ShotItem[]>([])
const totalEst = ref(0)

const sceneId = ref('')
const shotCode = ref('')
const desc = ref('')
const shotSize = ref('ms')
const duration = ref('')

async function load() {
  loading.value = true
  try {
    const [sc, sh, rep] = await Promise.all([
      preproductionApi.scenes(wsId.value, projectId.value),
      preproductionApi.shots(wsId.value, projectId.value),
      preproductionApi.shotReports(wsId.value, projectId.value),
    ])
    scenes.value = sc
    if (!sceneId.value && sc.length) sceneId.value = sc[0].id
    shots.value = sh
    totalEst.value = rep.total_estimated_seconds
  } finally {
    loading.value = false
  }
}

onMounted(load)
watch([wsId, projectId], load)

async function addShot() {
  if (!sceneId.value || !shotCode.value.trim() || !desc.value.trim()) return
  await preproductionApi.createShot(wsId.value, projectId.value, sceneId.value, {
    shot_code: shotCode.value.trim(),
    description: desc.value.trim(),
    shot_size: shotSize.value,
    estimated_duration_seconds: duration.value ? Number(duration.value) : null,
  })
  shotCode.value = ''
  desc.value = ''
  duration.value = ''
  await load()
}

async function approve(shot: ShotItem) {
  await preproductionApi.transitionShot(wsId.value, projectId.value, shot.scene_id, shot.id, 'approved')
  await load()
}
</script>

<template>
  <ProjectShellLayout>
    <div class="space-y-6">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h2 class="font-display text-xl font-semibold text-foreground">{{ t('preprod.shots.title') }}</h2>
          <p class="text-sm text-muted-foreground">{{ shots.length }} shots · {{ formatDurationSeconds(totalEst) }}</p>
        </div>

        <div class="flex flex-wrap gap-2 text-xs">
          <RouterLink :to="`/w/${wsId}/projects/${projectId}/screenplays`" class="rounded-md border border-border px-2.5 py-1 text-foreground hover:bg-muted">{{ t('preprod.tabs.screenplays') }}</RouterLink>
          <RouterLink :to="`/w/${wsId}/projects/${projectId}/scenes`" class="rounded-md border border-border px-2.5 py-1 text-foreground hover:bg-muted">{{ t('preprod.tabs.scenes') }}</RouterLink>
          <RouterLink :to="`/w/${wsId}/projects/${projectId}/breakdown`" class="rounded-md border border-border px-2.5 py-1 text-foreground hover:bg-muted">{{ t('preprod.tabs.breakdown') }}</RouterLink>
          <RouterLink :to="`/w/${wsId}/projects/${projectId}/shots`" class="rounded-md border border-primary bg-primary/10 px-2.5 py-1 font-medium text-[var(--primary-text)]">{{ t('preprod.tabs.shots') }}</RouterLink>
        </div>
      </div>

      <Card v-if="canManage && scenes.length > 0" class="p-4">
        <div class="grid gap-2 sm:grid-cols-5">
          <select v-model="sceneId" aria-label="Scene" class="h-10 rounded-md border border-border bg-background px-2 text-sm text-foreground">
            <option v-for="sc in scenes" :key="sc.id" :value="sc.id">{{ sc.scene_number }} — {{ sc.heading }}</option>
          </select>
          <Input v-model="shotCode" placeholder="1A" />
          <Input v-model="desc" :placeholder="t('preprod.shots.descPlaceholder')" />
          <select v-model="shotSize" aria-label="Shot size" class="h-10 rounded-md border border-border bg-background px-2 text-sm text-foreground">
            <option v-for="sz in ['ews','ws','fs','mws','ms','mcu','cu','ecu','insert','two_shot','ots','pov']" :key="sz" :value="sz">{{ sz.toUpperCase() }}</option>
          </select>
          <div class="flex gap-2">
            <Input v-model="duration" type="number" min="0" placeholder="detik" />
            <Button variant="primary" aria-label="Add shot" @click="addShot"><Plus class="h-4 w-4" aria-hidden="true" /></Button>
          </div>
        </div>
      </Card>

      <LoadingState v-if="loading && shots.length === 0" :label="t('common.loading')" />

      <Card v-else-if="shots.length === 0" class="p-8 text-center text-sm text-muted-foreground">
        <Camera class="mx-auto mb-2 h-6 w-6 opacity-60" aria-hidden="true" />
        {{ t('preprod.shots.empty') }}
      </Card>

      <Card v-else class="overflow-hidden">
        <div class="overflow-x-auto">
          <table class="w-full text-left text-sm">
            <thead class="border-b border-border bg-surface text-xs text-foreground">
              <tr>
                <th class="px-4 py-2.5">Shot</th>
                <th class="px-4 py-2.5">{{ t('preprod.shots.desc') }}</th>
                <th class="px-4 py-2.5">Framing</th>
                <th class="px-4 py-2.5">Est.</th>
                <th class="px-4 py-2.5">Status</th>
                <th class="px-4 py-2.5 text-right">{{ t('common.edit') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="sh in shots" :key="sh.id" class="border-b border-border/60 last:border-b-0">
                <td class="px-4 py-2.5 font-mono font-semibold text-foreground">{{ sh.shot_code }}</td>
                <td class="px-4 py-2.5 text-foreground">{{ sh.description }}</td>
                <td class="px-4 py-2.5 font-mono text-xs text-muted-foreground">{{ sh.shot_size?.toUpperCase() || '—' }}</td>
                <td class="px-4 py-2.5 font-mono text-xs text-muted-foreground">{{ formatDurationSeconds(sh.estimated_duration_seconds) }}</td>
                <td class="px-4 py-2.5"><Badge :variant="shotStatusVariant(sh.status)">{{ sh.status }}</Badge></td>
                <td class="px-4 py-2.5 text-right">
                  <Button v-if="canManage && sh.status !== 'approved'" size="sm" variant="outline" @click="approve(sh)">
                    <Check class="h-3.5 w-3.5" aria-hidden="true" />
                    <span>{{ t('preprod.shots.approve') }}</span>
                  </Button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </Card>
    </div>
  </ProjectShellLayout>
</template>
