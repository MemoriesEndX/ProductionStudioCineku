<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { ArrowDown, ArrowUp, Clapperboard } from 'lucide-vue-next'
import ProjectShellLayout from '@/features/projects/components/ProjectShellLayout.vue'
import Card from '@/components/ui/Card.vue'
import Badge from '@/components/ui/Badge.vue'
import Button from '@/components/ui/Button.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import { preproductionApi, type SceneItem } from '@/features/preproduction/services/preproductionApi'
import { intExtLabel } from '@/features/preproduction/utils/preproductionHelpers'
import { useWorkspace } from '@/stores/workspace'

const route = useRoute()
const { t } = useI18n()
const studio = useWorkspace()

const wsId = computed(() => String(route.params.workspace))
const projectId = computed(() => String(route.params.project))
const canManage = computed(() => studio.current?.permissions.includes('scripts.manage') ?? false)

const loading = ref(true)
const scenes = ref<SceneItem[]>([])

async function load() {
  loading.value = true
  try {
    scenes.value = await preproductionApi.scenes(wsId.value, projectId.value)
  } finally {
    loading.value = false
  }
}

onMounted(load)
watch([wsId, projectId], load)

async function move(index: number, delta: number) {
  const next = index + delta
  if (next < 0 || next >= scenes.value.length) return
  const arr = [...scenes.value]
  const [item] = arr.splice(index, 1)
  arr.splice(next, 0, item)
  scenes.value = arr
  await preproductionApi.reorderScenes(wsId.value, projectId.value, arr.map((s) => s.id))
}
</script>

<template>
  <ProjectShellLayout>
    <div class="space-y-6">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h2 class="font-display text-xl font-semibold text-foreground">{{ t('preprod.scenes.title') }}</h2>
          <p class="text-sm text-muted-foreground">{{ t('preprod.scenes.subtitle') }}</p>
        </div>

        <div class="flex flex-wrap gap-2 text-xs">
          <RouterLink :to="`/w/${wsId}/projects/${projectId}/screenplays`" class="rounded-md border border-border px-2.5 py-1 text-foreground hover:bg-muted">{{ t('preprod.tabs.screenplays') }}</RouterLink>
          <RouterLink :to="`/w/${wsId}/projects/${projectId}/scenes`" class="rounded-md border border-primary bg-primary/10 px-2.5 py-1 font-medium text-[var(--primary-text)]">{{ t('preprod.tabs.scenes') }}</RouterLink>
          <RouterLink :to="`/w/${wsId}/projects/${projectId}/breakdown`" class="rounded-md border border-border px-2.5 py-1 text-foreground hover:bg-muted">{{ t('preprod.tabs.breakdown') }}</RouterLink>
          <RouterLink :to="`/w/${wsId}/projects/${projectId}/shots`" class="rounded-md border border-border px-2.5 py-1 text-foreground hover:bg-muted">{{ t('preprod.tabs.shots') }}</RouterLink>
        </div>
      </div>

      <LoadingState v-if="loading && scenes.length === 0" :label="t('common.loading')" />

      <Card v-else-if="scenes.length === 0" class="p-8 text-center text-sm text-muted-foreground">
        <Clapperboard class="mx-auto mb-2 h-6 w-6 opacity-60" aria-hidden="true" />
        {{ t('preprod.scenes.empty') }}
      </Card>

      <div v-else class="space-y-2">
        <Card v-for="(sc, idx) in scenes" :key="sc.id" class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
          <div class="space-y-1">
            <div class="flex flex-wrap items-center gap-2">
              <span class="font-mono text-sm font-bold text-foreground">{{ sc.scene_number }}</span>
              <Badge variant="outline">{{ intExtLabel(sc.int_ext) }}</Badge>
              <Badge variant="outline">{{ sc.time_of_day }}</Badge>
              <Badge variant="outline">{{ sc.status }}</Badge>
            </div>
            <p class="font-medium text-foreground">{{ sc.heading }}</p>
            <p class="font-mono text-xs text-muted-foreground">
              {{ sc.characters_count }} char · {{ sc.breakdown_count }} elem · {{ sc.shots_count }} shots
            </p>
          </div>

          <div v-if="canManage" class="flex items-center gap-1">
            <Button size="sm" variant="ghost" :disabled="idx === 0" :aria-label="`Move scene ${sc.scene_number} up`" @click="move(idx, -1)">
              <ArrowUp class="h-4 w-4" aria-hidden="true" />
            </Button>
            <Button size="sm" variant="ghost" :disabled="idx === scenes.length - 1" :aria-label="`Move scene ${sc.scene_number} down`" @click="move(idx, 1)">
              <ArrowDown class="h-4 w-4" aria-hidden="true" />
            </Button>
          </div>
        </Card>
      </div>
    </div>
  </ProjectShellLayout>
</template>
