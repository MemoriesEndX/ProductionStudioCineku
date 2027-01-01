<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Users, ChevronLeft, ChevronRight } from 'lucide-vue-next'
import PageContainer from '@/components/common/PageContainer.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import ErrorState from '@/components/common/ErrorState.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import StatusBadge from '@/components/common/StatusBadge.vue'
import RoleBadge from '@/components/common/RoleBadge.vue'
import ConfirmActionDialog from '@/components/common/ConfirmActionDialog.vue'
import Table from '@/components/ui/Table.vue'
import Button from '@/components/ui/Button.vue'
import Avatar from '@/components/ui/Avatar.vue'
import Alert from '@/components/ui/Alert.vue'
import { useWorkspace } from '@/stores/workspace'
import { usePermissions } from '@/composables/usePermissions'
import { useToast } from '@/composables/useToast'
import { api, problem } from '@/services/api'

interface Role {
  id: string
  name: string
  code: string
  assignable: boolean
}

interface Member {
  id: string
  name: string
  email?: string
  owner: boolean
  status: string
  manageable: boolean
  roles: Role[]
}

const route = useRoute()
const studio = useWorkspace()
const { can } = usePermissions()
const { t, locale } = useI18n()
const toast = useToast()

const w = computed(() => studio.current)
const baseUrl = computed(() => `/workspaces/${route.params.workspace}`)

const loading = ref(false)
const loadError = ref('')
const actionError = ref('')
const busy = ref(false)

const members = ref<Member[]>([])
const roles = ref<Role[]>([])
const selectedRoles = ref<Record<string, string[]>>({})
const page = ref(1)
const lastPage = ref(1)

const removeTarget = ref<Member | null>(null)
const removeDialogOpen = ref(false)

async function loadMembers() {
  loading.value = true
  loadError.value = ''
  try {
    if (can('workspace.roles.manage')) {
      const rolesRes = await api.get(`${baseUrl.value}/roles`)
      roles.value = (rolesRes.data.data as Role[]).filter((r) => r.assignable)
    }
    const { data } = await api.get(`${baseUrl.value}/members`, {
      params: { page: page.value },
    })
    members.value = data.data
    lastPage.value = data.meta?.last_page ?? data.last_page ?? 1
    const map: Record<string, string[]> = {}
    for (const m of members.value) {
      map[m.id] = m.roles.map((r) => r.id)
    }
    selectedRoles.value = map
  } catch (e) {
    loadError.value = problem(e, locale.value)
  } finally {
    loading.value = false
  }
}

onMounted(loadMembers)

async function saveRoles(member: Member) {
  if (busy.value) return
  busy.value = true
  actionError.value = ''
  try {
    await api.put(`${baseUrl.value}/members/${member.id}/roles`, {
      roles: selectedRoles.value[member.id] ?? [],
    })
    await loadMembers()
    toast.success(t('workspace.saved'))
  } catch (e) {
    actionError.value = problem(e, locale.value)
  } finally {
    busy.value = false
  }
}

async function toggleStatus(member: Member) {
  if (busy.value) return
  busy.value = true
  actionError.value = ''
  const nextStatus = member.status === 'active' ? 'suspended' : 'active'
  try {
    await api.patch(`${baseUrl.value}/members/${member.id}`, { status: nextStatus })
    await loadMembers()
    toast.success(t('workspace.saved'))
  } catch (e) {
    actionError.value = problem(e, locale.value)
  } finally {
    busy.value = false
  }
}

function promptRemove(member: Member) {
  removeTarget.value = member
  removeDialogOpen.value = true
}

async function confirmRemove() {
  if (!removeTarget.value || busy.value) return
  busy.value = true
  actionError.value = ''
  try {
    await api.delete(`${baseUrl.value}/members/${removeTarget.value.id}`)
    removeDialogOpen.value = false
    removeTarget.value = null
    await loadMembers()
    toast.success(t('workspace.saved'))
  } catch (e) {
    removeDialogOpen.value = false
    actionError.value = problem(e, locale.value)
  } finally {
    busy.value = false
  }
}

function goPage(next: number) {
  if (next < 1 || next > lastPage.value) return
  page.value = next
  void loadMembers()
}
</script>

<template>
  <PageContainer v-if="w">
    <PageHeader
      :eyebrow="w.name"
      :title="t('nav.members')"
      :description="t('members.description')"
    />

    <Alert v-if="actionError" variant="destructive" class="mb-4">{{ actionError }}</Alert>

    <LoadingState v-if="loading" :rows="4" />
    <ErrorState v-else-if="loadError" :description="loadError" retryable @retry="loadMembers" />
    <EmptyState
      v-else-if="!members.length"
      :icon="Users"
      :title="t('members.emptyTitle')"
      :description="t('members.emptyDesc')"
    />

    <template v-else>
      <!-- Desktop Data Table -->
      <div class="hidden md:block">
        <Table>
          <thead class="border-b border-border bg-surface-elevated text-xs uppercase text-muted-foreground">
            <tr>
              <th class="px-4 py-3 font-medium">{{ t('members.colMember') }}</th>
              <th class="px-4 py-3 font-medium">{{ t('members.colStatus') }}</th>
              <th class="px-4 py-3 font-medium">{{ t('members.colRoles') }}</th>
              <th class="px-4 py-3 text-right font-medium">{{ t('members.colActions') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-border">
            <tr v-for="m in members" :key="m.id" class="hover:bg-accent/40">
              <td class="px-4 py-3">
                <div class="flex items-center gap-3">
                  <Avatar :name="m.name" size="sm" />
                  <div>
                    <p class="font-medium text-foreground">{{ m.name }}</p>
                    <p v-if="m.email" class="text-xs text-muted-foreground">{{ m.email }}</p>
                  </div>
                </div>
              </td>
              <td class="px-4 py-3">
                <StatusBadge :status="m.status" />
              </td>
              <td class="px-4 py-3">
                <div v-if="m.manageable && roles.length" class="flex flex-wrap gap-2">
                  <label
                    v-for="r in roles"
                    :key="r.id"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded border border-border bg-background px-2 py-1 text-xs"
                  >
                    <input
                      v-model="selectedRoles[m.id]"
                      type="checkbox"
                      :value="r.id"
                      class="accent-primary"
                    />
                    <span>{{ r.name }}</span>
                  </label>
                </div>
                <div v-else class="flex flex-wrap gap-1.5">
                  <RoleBadge
                    v-for="r in m.roles"
                    :key="r.id"
                    :name="r.name"
                    :owner="m.owner"
                  />
                </div>
              </td>
              <td class="px-4 py-3 text-right">
                <div v-if="m.manageable" class="inline-flex flex-wrap justify-end gap-1.5">
                  <Button
                    v-if="roles.length"
                    variant="outline"
                    size="sm"
                    :disabled="busy"
                    @click="saveRoles(m)"
                  >
                    {{ t('members.saveRoles') }}
                  </Button>
                  <Button
                    variant="ghost"
                    size="sm"
                    :disabled="busy"
                    @click="toggleStatus(m)"
                  >
                    {{ m.status === 'active' ? t('members.suspend') : t('members.reactivate') }}
                  </Button>
                  <Button
                    variant="destructive"
                    size="sm"
                    :disabled="busy"
                    @click="promptRemove(m)"
                  >
                    {{ t('members.remove') }}
                  </Button>
                </div>
                <span v-else class="text-xs text-muted-foreground">—</span>
              </td>
            </tr>
          </tbody>
        </Table>
      </div>

      <!-- Mobile Card List (also preserves <article> semantics) -->
      <div class="space-y-3 md:hidden">
        <article
          v-for="m in members"
          :key="m.id"
          class="space-y-3 rounded-lg border border-border bg-surface p-4"
        >
          <div class="flex items-start justify-between gap-2">
            <div class="flex items-center gap-2.5">
              <Avatar :name="m.name" size="sm" />
              <div>
                <p class="font-medium text-foreground">{{ m.name }}</p>
                <p v-if="m.email" class="text-xs text-muted-foreground">{{ m.email }}</p>
              </div>
            </div>
            <StatusBadge :status="m.status" />
          </div>

          <div v-if="m.manageable && roles.length" class="flex flex-wrap gap-2">
            <label
              v-for="r in roles"
              :key="r.id"
              class="inline-flex cursor-pointer items-center gap-1.5 rounded border border-border bg-background px-2 py-1 text-xs"
            >
              <input
                v-model="selectedRoles[m.id]"
                type="checkbox"
                :value="r.id"
                class="accent-primary"
              />
              <span>{{ r.name }}</span>
            </label>
          </div>
          <div v-else class="flex flex-wrap gap-1.5">
            <RoleBadge v-for="r in m.roles" :key="r.id" :name="r.name" :owner="m.owner" />
          </div>

          <div v-if="m.manageable" class="flex flex-wrap gap-2 border-t border-border pt-3">
            <Button
              v-if="roles.length"
              variant="outline"
              size="sm"
              :disabled="busy"
              @click="saveRoles(m)"
            >
              {{ t('members.saveRoles') }}
            </Button>
            <Button variant="ghost" size="sm" :disabled="busy" @click="toggleStatus(m)">
              {{ m.status === 'active' ? t('members.suspend') : t('members.reactivate') }}
            </Button>
            <Button variant="destructive" size="sm" :disabled="busy" @click="promptRemove(m)">
              {{ t('members.remove') }}
            </Button>
          </div>
        </article>
      </div>

      <!-- Pagination -->
      <div v-if="lastPage > 1" class="mt-4 flex items-center justify-between text-sm">
        <span class="text-muted-foreground">
          {{ t('common.pageOf', { page, total: lastPage }) }}
        </span>
        <div class="flex items-center gap-2">
          <Button variant="outline" size="sm" :disabled="page <= 1" @click="goPage(page - 1)">
            <ChevronLeft class="h-4 w-4" aria-hidden="true" />
            <span>{{ t('common.prev') }}</span>
          </Button>
          <Button variant="outline" size="sm" :disabled="page >= lastPage" @click="goPage(page + 1)">
            <span>{{ t('common.next') }}</span>
            <ChevronRight class="h-4 w-4" aria-hidden="true" />
          </Button>
        </div>
      </div>
    </template>

    <ConfirmActionDialog
      v-model:open="removeDialogOpen"
      :title="t('members.removeConfirmTitle')"
      :description="t('members.removeConfirmDesc', { name: removeTarget?.name || '' })"
      :confirm-label="t('members.remove')"
      :loading="busy"
      @confirm="confirmRemove"
    />
  </PageContainer>
</template>
