<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Plus } from 'lucide-vue-next'
import ProjectShellLayout from '@/features/projects/components/ProjectShellLayout.vue'
import Card from '@/components/ui/Card.vue'
import Badge from '@/components/ui/Badge.vue'
import Button from '@/components/ui/Button.vue'
import Input from '@/components/ui/Input.vue'
import { preproductionApi } from '@/features/preproduction/services/preproductionApi'
import { useWorkspace } from '@/stores/workspace'

const route = useRoute()
const { t } = useI18n()
const studio = useWorkspace()

const wsId = computed(() => String(route.params.workspace))
const projectId = computed(() => String(route.params.project))
const canManage = computed(() => studio.current?.permissions.includes('scripts.manage') ?? false)

const categories = ref<{ id: string; code: string; name: string; color: string }[]>([])
const elements = ref<{ id: string; name: string; category?: { name: string; color: string }; scene_associations_count: number }[]>([])
const characters = ref<{ id: string; name: string; character_type: string; casting_status: string; scenes_count: number; performer_name: string | null }[]>([])
const locations = ref<{ id: string; name: string; int_ext: string; status: string; scenes_count: number }[]>([])

const newElName = ref('')
const newElCat = ref('')
const newCharName = ref('')
const newLocName = ref('')

async function load() {
  const [cats, els, chars, locs] = await Promise.all([
    preproductionApi.categories(wsId.value, projectId.value),
    preproductionApi.elements(wsId.value, projectId.value),
    preproductionApi.characters(wsId.value, projectId.value),
    preproductionApi.locations(wsId.value, projectId.value),
  ])
  categories.value = cats
  if (!newElCat.value && cats.length) newElCat.value = cats[0].id
  elements.value = els
  characters.value = chars
  locations.value = locs
}

onMounted(load)
watch([wsId, projectId], load)

async function addElement() {
  if (!newElName.value.trim() || !newElCat.value) return
  await preproductionApi.createElement(wsId.value, projectId.value, { category_id: newElCat.value, name: newElName.value.trim() })
  newElName.value = ''
  await load()
}

async function addCharacter() {
  if (!newCharName.value.trim()) return
  await preproductionApi.createCharacter(wsId.value, projectId.value, { name: newCharName.value.trim(), character_type: 'supporting' })
  newCharName.value = ''
  await load()
}

async function addLocation() {
  if (!newLocName.value.trim()) return
  await preproductionApi.createLocation(wsId.value, projectId.value, { name: newLocName.value.trim(), int_ext: 'int', status: 'proposed' })
  newLocName.value = ''
  await load()
}
</script>

<template>
  <ProjectShellLayout>
    <div class="space-y-6">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h2 class="font-display text-xl font-semibold text-foreground">{{ t('preprod.breakdown.title') }}</h2>
          <p class="text-sm text-muted-foreground">{{ t('preprod.breakdown.subtitle') }}</p>
        </div>

        <div class="flex flex-wrap gap-2 text-xs">
          <RouterLink :to="`/w/${wsId}/projects/${projectId}/screenplays`" class="rounded-md border border-border px-2.5 py-1 text-foreground hover:bg-muted">{{ t('preprod.tabs.screenplays') }}</RouterLink>
          <RouterLink :to="`/w/${wsId}/projects/${projectId}/scenes`" class="rounded-md border border-border px-2.5 py-1 text-foreground hover:bg-muted">{{ t('preprod.tabs.scenes') }}</RouterLink>
          <RouterLink :to="`/w/${wsId}/projects/${projectId}/breakdown`" class="rounded-md border border-primary bg-primary/10 px-2.5 py-1 font-medium text-[var(--primary-text)]">{{ t('preprod.tabs.breakdown') }}</RouterLink>
          <RouterLink :to="`/w/${wsId}/projects/${projectId}/shots`" class="rounded-md border border-border px-2.5 py-1 text-foreground hover:bg-muted">{{ t('preprod.tabs.shots') }}</RouterLink>
        </div>
      </div>

      <div class="grid gap-6 lg:grid-cols-3">
        <!-- Breakdown Elements -->
        <Card class="space-y-3 p-4">
          <h3 class="text-sm font-semibold text-foreground">{{ t('preprod.breakdown.elements') }} ({{ elements.length }})</h3>
          <div v-if="canManage" class="flex flex-col gap-2">
            <select v-model="newElCat" aria-label="Breakdown category" class="h-9 rounded-md border border-border bg-background px-2 text-xs text-foreground">
              <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
            </select>
            <div class="flex gap-2">
              <Input v-model="newElName" :placeholder="t('preprod.breakdown.elementPlaceholder')" />
              <Button size="sm" variant="outline" aria-label="Add breakdown element" @click="addElement"><Plus class="h-4 w-4" aria-hidden="true" /></Button>
            </div>
          </div>
          <ul class="space-y-2 text-sm">
            <li v-for="el in elements" :key="el.id" class="flex items-center justify-between rounded border border-border px-3 py-2">
              <span class="text-foreground">{{ el.name }}</span>
              <Badge variant="outline">{{ el.category?.name }}</Badge>
            </li>
          </ul>
        </Card>

        <!-- Characters -->
        <Card class="space-y-3 p-4">
          <h3 class="text-sm font-semibold text-foreground">{{ t('preprod.breakdown.characters') }} ({{ characters.length }})</h3>
          <div v-if="canManage" class="flex gap-2">
            <Input v-model="newCharName" :placeholder="t('preprod.breakdown.characterPlaceholder')" />
            <Button size="sm" variant="outline" aria-label="Add character" @click="addCharacter"><Plus class="h-4 w-4" aria-hidden="true" /></Button>
          </div>
          <ul class="space-y-2 text-sm">
            <li v-for="ch in characters" :key="ch.id" class="flex items-center justify-between rounded border border-border px-3 py-2">
              <div>
                <div class="text-foreground">{{ ch.name }}</div>
                <div class="text-xs text-muted-foreground">{{ ch.casting_status }} · {{ ch.scenes_count }} scenes</div>
              </div>
              <Badge variant="outline">{{ ch.character_type }}</Badge>
            </li>
          </ul>
        </Card>

        <!-- Production Locations -->
        <Card class="space-y-3 p-4">
          <h3 class="text-sm font-semibold text-foreground">{{ t('preprod.breakdown.locations') }} ({{ locations.length }})</h3>
          <div v-if="canManage" class="flex gap-2">
            <Input v-model="newLocName" :placeholder="t('preprod.breakdown.locationPlaceholder')" />
            <Button size="sm" variant="outline" aria-label="Add location" @click="addLocation"><Plus class="h-4 w-4" aria-hidden="true" /></Button>
          </div>
          <ul class="space-y-2 text-sm">
            <li v-for="loc in locations" :key="loc.id" class="flex items-center justify-between rounded border border-border px-3 py-2">
              <div>
                <div class="text-foreground">{{ loc.name }}</div>
                <div class="text-xs text-muted-foreground">{{ loc.scenes_count }} scenes</div>
              </div>
              <Badge variant="outline">{{ loc.status }}</Badge>
            </li>
          </ul>
        </Card>
      </div>
    </div>
  </ProjectShellLayout>
</template>
