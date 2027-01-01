<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Check, ChevronsUpDown, Plus, Search, Building2 } from 'lucide-vue-next'
import { DropdownMenuItem, DropdownMenuSeparator } from 'reka-ui'
import DropdownMenu from '@/components/ui/DropdownMenu.vue'
import Avatar from '@/components/ui/Avatar.vue'
import Spinner from '@/components/ui/Spinner.vue'
import { useWorkspace } from '@/stores/workspace'
import { useAuth } from '@/stores/auth'
import { problem } from '@/services/api'

withDefaults(
  defineProps<{
    collapsed?: boolean
  }>(),
  {
    collapsed: false,
  },
)

const emit = defineEmits<{
  switched: []
}>()

const studio = useWorkspace()
const auth = useAuth()
const router = useRouter()
const { t, locale } = useI18n()

const open = ref(false)
const query = ref('')
const loadError = ref('')

const filtered = computed(() => {
  const q = query.value.trim().toLowerCase()
  if (!q) return studio.list
  return studio.list.filter(
    (w) => w.name.toLowerCase().includes(q) || w.slug.toLowerCase().includes(q),
  )
})

async function ensureLoaded() {
  loadError.value = ''
  try {
    await studio.load()
  } catch (e) {
    loadError.value = problem(e, locale.value)
  }
}

onMounted(() => {
  if (auth.user?.verified && !studio.list.length) {
    void ensureLoaded()
  }
})

async function switchTo(id: string) {
  open.value = false
  query.value = ''
  emit('switched')
  if (studio.current?.id === id) return
  await router.push(`/w/${id}`)
}

function goCreate() {
  open.value = false
  query.value = ''
  emit('switched')
  void router.push('/workspaces/new')
}
</script>

<template>
  <DropdownMenu v-model:open="open" align="start" class="w-64 p-1.5">
    <template #trigger>
      <button
        type="button"
        :aria-label="collapsed ? t('switcher.label') : undefined"
        class="flex w-full items-center gap-2.5 rounded-lg border border-border bg-surface px-2.5 py-2 text-left text-sm transition-colors hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
        :class="collapsed && 'justify-center px-1.5'"
        @click="ensureLoaded"
      >
        <Avatar
          v-if="studio.current"
          :name="studio.current.name"
          size="sm"
          class="shrink-0"
        />
        <span
          v-else
          class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-md border border-border bg-surface-elevated text-muted-foreground"
        >
          <Building2 class="h-4 w-4" aria-hidden="true" />
        </span>
        <span v-if="!collapsed" class="min-w-0 flex-1">
          <span class="block truncate font-medium text-foreground">
            {{ studio.current?.name || t('switcher.select') }}
          </span>
          <span class="block truncate text-[11px] text-muted-foreground">
            {{ studio.current ? (studio.current.owner ? t('roles.owner') : t('switcher.active')) : t('switcher.noWorkspace') }}
          </span>
        </span>
        <ChevronsUpDown
          v-if="!collapsed"
          class="h-4 w-4 shrink-0 text-muted-foreground"
          aria-hidden="true"
        />
      </button>
    </template>

    <div class="px-1.5 pb-1.5">
      <div class="relative flex items-center">
        <Search
          class="pointer-events-none absolute left-2.5 h-3.5 w-3.5 text-muted-foreground"
          aria-hidden="true"
        />
        <input
          v-model="query"
          type="search"
          :placeholder="t('switcher.search')"
          :aria-label="t('switcher.search')"
          class="h-8 w-full rounded-md border border-border bg-background py-1 pr-2 pl-8 text-xs text-foreground placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
          @keydown.stop
        />
      </div>
    </div>

    <div v-if="studio.loadingList" class="flex items-center justify-center py-4">
      <Spinner size="sm" />
    </div>
    <p v-else-if="loadError" class="px-2.5 py-2 text-xs text-destructive" role="alert">
      {{ loadError }}
    </p>
    <p v-else-if="!filtered.length" class="px-2.5 py-3 text-center text-xs text-muted-foreground">
      {{ t('switcher.empty') }}
    </p>
    <div v-else class="max-h-56 overflow-y-auto">
      <DropdownMenuItem
        v-for="item in filtered"
        :key="item.id"
        class="flex cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-sm text-foreground outline-none select-none data-[highlighted]:bg-accent"
        @select="switchTo(item.id)"
      >
        <Avatar :name="item.name" size="sm" class="h-6 w-6 text-[10px]" />
        <span class="min-w-0 flex-1 truncate">{{ item.name }}</span>
        <Check
          v-if="studio.current?.id === item.id"
          class="h-4 w-4 shrink-0 text-primary"
          aria-hidden="true"
        />
      </DropdownMenuItem>
    </div>

    <DropdownMenuSeparator class="my-1.5 h-px bg-border" />

    <DropdownMenuItem
      class="flex cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-xs font-medium text-primary-text outline-none select-none data-[highlighted]:bg-accent"
      @select="goCreate"
    >
      <Plus class="h-3.5 w-3.5" aria-hidden="true" />
      <span>{{ t('switcher.create') }}</span>
    </DropdownMenuItem>
  </DropdownMenu>
</template>
