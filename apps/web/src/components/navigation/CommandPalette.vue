<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Search, ArrowRight, Sun, Moon, Monitor, Languages, Building2, Plus } from 'lucide-vue-next'
import Dialog from '@/components/ui/Dialog.vue'
import { NAVIGATION_ITEMS } from '@/config/navigation'
import { useWorkspace } from '@/stores/workspace'
import { usePermissions } from '@/composables/usePermissions'
import { useTheme } from '@/composables/useTheme'

const open = defineModel<boolean>('open', { default: false })

const router = useRouter()
const studio = useWorkspace()
const { can } = usePermissions()
const { setTheme } = useTheme()
const { t, locale } = useI18n()

const query = ref('')
const activeIndex = ref(0)

interface PaletteItem {
  id: string
  group: string
  label: string
  hint?: string
  icon: typeof ArrowRight
  action: () => void
}

const items = computed<PaletteItem[]>(() => {
  const list: PaletteItem[] = []
  const wid = studio.current?.id

  for (const nav of NAVIGATION_ITEMS) {
    if (nav.planned || !nav.to) continue
    if (nav.requiresWorkspace && !wid) continue
    if (nav.permission && !can(nav.permission)) continue
    const target = nav.to(wid)
    list.push({
      id: `nav-${nav.id}`,
      group: t('commandPalette.navigation'),
      label: t(nav.labelKey),
      hint: target,
      icon: nav.icon as typeof ArrowRight,
      action: () => {
        open.value = false
        void router.push(target)
      },
    })
  }

  if (wid && can('projects.create')) {
    list.push({
      id: 'action-new-project',
      group: t('commandPalette.actions'),
      label: t('projects.createAction'),
      hint: `/w/${wid}/projects/new`,
      icon: Plus,
      action: () => {
        open.value = false
        void router.push(`/w/${wid}/projects/new`)
      },
    })
  }

  for (const ws of studio.list) {
    list.push({
      id: `ws-${ws.id}`,
      group: t('commandPalette.workspaces'),
      label: ws.name,
      hint: ws.slug,
      icon: Building2,
      action: () => {
        open.value = false
        void router.push(`/w/${ws.id}`)
      },
    })
  }

  list.push(
    {
      id: 'theme-dark',
      group: t('commandPalette.actions'),
      label: `${t('appearance.themeLabel')}: ${t('appearance.dark')}`,
      icon: Moon,
      action: () => {
        setTheme('dark')
        open.value = false
      },
    },
    {
      id: 'theme-light',
      group: t('commandPalette.actions'),
      label: `${t('appearance.themeLabel')}: ${t('appearance.light')}`,
      icon: Sun,
      action: () => {
        setTheme('light')
        open.value = false
      },
    },
    {
      id: 'theme-system',
      group: t('commandPalette.actions'),
      label: `${t('appearance.themeLabel')}: ${t('appearance.system')}`,
      icon: Monitor,
      action: () => {
        setTheme('system')
        open.value = false
      },
    },
    {
      id: 'lang-toggle',
      group: t('commandPalette.actions'),
      label:
        locale.value === 'id-ID'
          ? 'Switch language to English (en-US)'
          : 'Ubah bahasa ke Indonesia (id-ID)',
      icon: Languages,
      action: () => {
        const next = locale.value === 'id-ID' ? 'en-US' : 'id-ID'
        locale.value = next
        if (typeof localStorage !== 'undefined') localStorage.setItem('cineku:locale', next)
        open.value = false
      },
    },
  )

  const q = query.value.trim().toLowerCase()
  if (!q) return list
  return list.filter(
    (item) =>
      item.label.toLowerCase().includes(q) ||
      item.group.toLowerCase().includes(q) ||
      (item.hint && item.hint.toLowerCase().includes(q)),
  )
})

watch(open, (val) => {
  if (val) {
    query.value = ''
    activeIndex.value = 0
  }
})

watch(items, (list) => {
  if (activeIndex.value >= list.length) {
    activeIndex.value = 0
  }
})

function onKeydown(e: KeyboardEvent) {
  if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
    e.preventDefault()
    open.value = !open.value
  }
}

function handleListKeydown(e: KeyboardEvent) {
  if (!items.value.length) return
  if (e.key === 'ArrowDown') {
    e.preventDefault()
    activeIndex.value = (activeIndex.value + 1) % items.value.length
  } else if (e.key === 'ArrowUp') {
    e.preventDefault()
    activeIndex.value = (activeIndex.value - 1 + items.value.length) % items.value.length
  } else if (e.key === 'Enter') {
    e.preventDefault()
    items.value[activeIndex.value]?.action()
  }
}

onMounted(() => window.addEventListener('keydown', onKeydown))
onUnmounted(() => window.removeEventListener('keydown', onKeydown))
</script>

<template>
  <Dialog
    v-model:open="open"
    :title="t('commandPalette.title')"
    :description="t('commandPalette.description')"
    class="p-0"
  >
    <div class="border-b border-border px-4 py-3">
      <div class="relative flex items-center">
        <Search class="mr-2.5 h-4 w-4 shrink-0 text-muted-foreground" aria-hidden="true" />
        <input
          v-model="query"
          type="search"
          autofocus
          :placeholder="t('commandPalette.placeholder')"
          :aria-label="t('commandPalette.placeholder')"
          :aria-activedescendant="items[activeIndex] ? 'cmd-opt-' + items[activeIndex].id : undefined"
          class="w-full bg-transparent text-sm text-foreground placeholder:text-muted-foreground focus:outline-none"
          @keydown="handleListKeydown"
        />
      </div>
    </div>

    <div
      role="listbox"
      :aria-label="t('commandPalette.results')"
      class="max-h-80 overflow-y-auto p-2"
    >
      <p
        v-if="!items.length"
        class="px-4 py-8 text-center text-sm text-muted-foreground"
      >
        {{ t('commandPalette.empty') }}
      </p>
      <button
        v-for="(item, idx) in items"
        :id="'cmd-opt-' + item.id"
        :key="item.id"
        type="button"
        role="option"
        :aria-selected="idx === activeIndex"
        class="flex w-full items-center justify-between gap-3 rounded-md px-3 py-2 text-left text-sm transition-colors"
        :class="
          idx === activeIndex
            ? 'bg-accent text-foreground'
            : 'text-foreground hover:bg-accent/60'
        "
        @mouseenter="activeIndex = idx"
        @click="item.action()"
      >
        <span class="flex min-w-0 items-center gap-2.5">
          <component :is="item.icon" class="h-4 w-4 shrink-0 text-muted-foreground" aria-hidden="true" />
          <span class="truncate">{{ item.label }}</span>
        </span>
        <span class="shrink-0 text-xs text-muted-foreground">{{ item.group }}</span>
      </button>
    </div>
  </Dialog>
</template>
