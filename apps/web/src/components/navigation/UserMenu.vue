<script setup lang="ts">
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { UserCircle, Palette, LogOut, Languages, ChevronsUpDown } from 'lucide-vue-next'
import { DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator } from 'reka-ui'
import DropdownMenu from '@/components/ui/DropdownMenu.vue'
import Avatar from '@/components/ui/Avatar.vue'
import { useAuth } from '@/stores/auth'
import { useToast } from '@/composables/useToast'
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
  navigate: []
}>()

const auth = useAuth()
const router = useRouter()
const { t, locale } = useI18n()
const toast = useToast()

function go(path: string) {
  emit('navigate')
  void router.push(path)
}

function toggleLocale() {
  const next = locale.value === 'id-ID' ? 'en-US' : 'id-ID'
  locale.value = next
  if (typeof localStorage !== 'undefined') {
    localStorage.setItem('cineku:locale', next)
  }
}

async function handleLogout() {
  try {
    await auth.logout()
    emit('navigate')
    await router.replace('/login')
  } catch (e) {
    toast.error(t('common.errorTitle'), problem(e, locale.value))
  }
}
</script>

<template>
  <DropdownMenu align="start" side="top" class="w-60 p-1.5">
    <template #trigger>
      <button
        type="button"
        :aria-label="collapsed ? t('userMenu.label') : undefined"
        class="flex w-full items-center gap-2.5 rounded-lg border border-transparent px-2 py-2 text-left text-sm transition-colors hover:border-border hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
        :class="collapsed && 'justify-center px-1.5'"
      >
        <Avatar :name="auth.user?.name" size="sm" class="shrink-0" />
        <span v-if="!collapsed" class="min-w-0 flex-1">
          <span class="block truncate text-sm font-medium text-foreground">
            {{ auth.user?.name }}
          </span>
          <span class="block truncate text-xs text-muted-foreground">
            {{ auth.user?.email }}
          </span>
        </span>
        <ChevronsUpDown
          v-if="!collapsed"
          class="h-4 w-4 shrink-0 text-muted-foreground"
          aria-hidden="true"
        />
      </button>
    </template>

    <DropdownMenuLabel class="px-2 py-1.5">
      <p class="truncate text-sm font-medium text-foreground">{{ auth.user?.name }}</p>
      <p class="truncate text-xs text-muted-foreground">{{ auth.user?.email }}</p>
    </DropdownMenuLabel>

    <DropdownMenuSeparator class="my-1 h-px bg-border" />

    <DropdownMenuItem
      class="flex cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-sm text-foreground outline-none select-none data-[highlighted]:bg-accent"
      @select="go('/settings/profile')"
    >
      <UserCircle class="h-4 w-4 text-muted-foreground" aria-hidden="true" />
      <span>{{ t('nav.profile') }}</span>
    </DropdownMenuItem>

    <DropdownMenuItem
      class="flex cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-sm text-foreground outline-none select-none data-[highlighted]:bg-accent"
      @select="go('/settings/appearance')"
    >
      <Palette class="h-4 w-4 text-muted-foreground" aria-hidden="true" />
      <span>{{ t('nav.appearance') }}</span>
    </DropdownMenuItem>

    <DropdownMenuItem
      class="flex cursor-pointer items-center justify-between gap-2 rounded-md px-2 py-1.5 text-sm text-foreground outline-none select-none data-[highlighted]:bg-accent"
      @select="toggleLocale"
    >
      <span class="flex items-center gap-2">
        <Languages class="h-4 w-4 text-muted-foreground" aria-hidden="true" />
        <span>{{ t('appearance.languageLabel') }}</span>
      </span>
      <span class="font-mono text-xs text-muted-foreground">
        {{ locale === 'id-ID' ? 'ID' : 'EN' }}
      </span>
    </DropdownMenuItem>

    <DropdownMenuSeparator class="my-1 h-px bg-border" />

    <DropdownMenuItem
      class="flex cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-sm text-destructive outline-none select-none data-[highlighted]:bg-destructive-subtle"
      @select="handleLogout"
    >
      <LogOut class="h-4 w-4" aria-hidden="true" />
      <span>{{ t('logout') }}</span>
    </DropdownMenuItem>
  </DropdownMenu>
</template>
