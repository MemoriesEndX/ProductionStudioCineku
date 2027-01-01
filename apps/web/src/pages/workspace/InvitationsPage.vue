<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Mail, Send, RefreshCw, Trash2, ChevronLeft, ChevronRight } from 'lucide-vue-next'
import PageContainer from '@/components/common/PageContainer.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import FormField from '@/components/common/FormField.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import ErrorState from '@/components/common/ErrorState.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import StatusBadge from '@/components/common/StatusBadge.vue'
import ConfirmActionDialog from '@/components/common/ConfirmActionDialog.vue'
import Card from '@/components/ui/Card.vue'
import CardHeader from '@/components/ui/CardHeader.vue'
import CardTitle from '@/components/ui/CardTitle.vue'
import CardContent from '@/components/ui/CardContent.vue'
import Table from '@/components/ui/Table.vue'
import Input from '@/components/ui/Input.vue'
import Select from '@/components/ui/Select.vue'
import Button from '@/components/ui/Button.vue'
import Alert from '@/components/ui/Alert.vue'
import { useWorkspace } from '@/stores/workspace'
import { usePermissions } from '@/composables/usePermissions'
import { useToast } from '@/composables/useToast'
import { api, extractFieldErrors, problem } from '@/services/api'
import { formatDateTime } from '@/utils/format'

interface Role {
  id: string
  name: string
  code: string
  assignable: boolean
}

interface Invitation {
  id: string
  email: string
  role?: { id: string; name: string } | null
  status?: string
  expires_at: string
  created_at?: string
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
const busy = ref(false)
const formError = ref('')
const fieldErrors = ref<Record<string, string>>({})
const statusMessage = ref('')

const roles = ref<Role[]>([])
const invitations = ref<Invitation[]>([])
const page = ref(1)
const lastPage = ref(1)

const revokeTarget = ref<Invitation | null>(null)
const revokeDialogOpen = ref(false)

async function loadInvitations() {
  loading.value = true
  loadError.value = ''
  try {
    if (can('workspace.roles.manage')) {
      const rolesRes = await api.get(`${baseUrl.value}/roles`)
      roles.value = (rolesRes.data.data as Role[]).filter((r) => r.assignable)
    }
    const { data } = await api.get(`${baseUrl.value}/invitations`, {
      params: { page: page.value },
    })
    invitations.value = data.data
    lastPage.value = data.meta?.last_page ?? data.last_page ?? 1
  } catch (e) {
    loadError.value = problem(e, locale.value)
  } finally {
    loading.value = false
  }
}

onMounted(loadInvitations)

async function sendInvitation(event: Event) {
  if (busy.value) return
  const form = event.target as HTMLFormElement
  const values = Object.fromEntries(new FormData(form)) as Record<string, string>
  formError.value = ''
  fieldErrors.value = {}
  statusMessage.value = ''
  busy.value = true
  try {
    await api.post(`${baseUrl.value}/invitations`, values)
    form.reset()
    statusMessage.value = t('invitations.sent')
    toast.success(t('invitations.sent'))
    await loadInvitations()
  } catch (e) {
    fieldErrors.value = extractFieldErrors(e)
    formError.value = problem(e, locale.value)
  } finally {
    busy.value = false
  }
}

async function resendInvitation(inv: Invitation) {
  if (busy.value) return
  busy.value = true
  formError.value = ''
  try {
    await api.post(`${baseUrl.value}/invitations/${inv.id}/resend`)
    toast.success(t('invitations.resent'))
    await loadInvitations()
  } catch (e) {
    formError.value = problem(e, locale.value)
  } finally {
    busy.value = false
  }
}

function promptRevoke(inv: Invitation) {
  revokeTarget.value = inv
  revokeDialogOpen.value = true
}

async function confirmRevoke() {
  if (!revokeTarget.value || busy.value) return
  busy.value = true
  formError.value = ''
  try {
    await api.delete(`${baseUrl.value}/invitations/${revokeTarget.value.id}`)
    revokeDialogOpen.value = false
    revokeTarget.value = null
    toast.success(t('invitations.revoked'))
    await loadInvitations()
  } catch (e) {
    revokeDialogOpen.value = false
    formError.value = problem(e, locale.value)
  } finally {
    busy.value = false
  }
}

function invitationStatus(inv: Invitation): string {
  if (inv.status) return inv.status
  return new Date(inv.expires_at).getTime() < Date.now() ? 'expired' : 'pending'
}

function goPage(next: number) {
  if (next < 1 || next > lastPage.value) return
  page.value = next
  void loadInvitations()
}
</script>

<template>
  <PageContainer v-if="w">
    <PageHeader
      :eyebrow="w.name"
      :title="t('nav.invitations')"
      :description="t('invitations.description')"
    />

    <div class="space-y-6">
      <!-- Create Invitation Form -->
      <Card>
        <CardHeader>
          <CardTitle>{{ t('invitations.createTitle') }}</CardTitle>
        </CardHeader>
        <CardContent class="space-y-4">
          <Alert v-if="formError" variant="destructive">{{ formError }}</Alert>
          <Alert v-if="statusMessage" variant="success">{{ statusMessage }}</Alert>

          <form class="grid gap-4 sm:grid-cols-[1fr_200px_auto] sm:items-end" @submit.prevent="sendInvitation">
            <FormField label="Email" for-id="invite-email" required :error="fieldErrors.email">
              <Input
                id="invite-email"
                type="email"
                name="email"
                required
                maxlength="254"
                placeholder="crew@studio.example"
                :error="Boolean(fieldErrors.email)"
              />
            </FormField>

            <FormField
              v-if="roles.length"
              :label="t('invitations.role')"
              for-id="invite-role"
              required
              :error="fieldErrors.role_id"
            >
              <Select id="invite-role" name="role_id" required>
                <option v-for="r in roles" :key="r.id" :value="r.id">{{ r.name }}</option>
              </Select>
            </FormField>

            <Button type="submit" :loading="busy">
              <Send class="h-4 w-4" aria-hidden="true" />
              <span>{{ t('invitations.send') }}</span>
            </Button>
          </form>
        </CardContent>
      </Card>

      <!-- Invitations List -->
      <LoadingState v-if="loading" :rows="3" />
      <ErrorState v-else-if="loadError" :description="loadError" retryable @retry="loadInvitations" />
      <EmptyState
        v-else-if="!invitations.length"
        :icon="Mail"
        :title="t('invitations.emptyTitle')"
        :description="t('invitations.emptyDesc')"
      />

      <template v-else>
        <Table>
          <thead class="border-b border-border bg-surface-elevated text-xs uppercase text-muted-foreground">
            <tr>
              <th class="px-4 py-3 font-medium">Email</th>
              <th class="px-4 py-3 font-medium">{{ t('invitations.role') }}</th>
              <th class="px-4 py-3 font-medium">{{ t('members.colStatus') }}</th>
              <th class="px-4 py-3 font-medium">{{ t('invitations.expiresAt') }}</th>
              <th class="px-4 py-3 text-right font-medium">{{ t('members.colActions') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-border">
            <tr v-for="inv in invitations" :key="inv.id" class="hover:bg-accent/40">
              <td class="px-4 py-3 font-medium text-foreground">{{ inv.email }}</td>
              <td class="px-4 py-3 text-muted-foreground">{{ inv.role?.name || '—' }}</td>
              <td class="px-4 py-3">
                <StatusBadge :status="invitationStatus(inv)" />
              </td>
              <td class="px-4 py-3 text-xs text-muted-foreground">
                {{ formatDateTime(inv.expires_at, locale, w.timezone) }}
              </td>
              <td class="px-4 py-3 text-right">
                <div class="inline-flex justify-end gap-1.5">
                  <Button
                    variant="outline"
                    size="sm"
                    :disabled="busy"
                    @click="resendInvitation(inv)"
                  >
                    <RefreshCw class="h-3.5 w-3.5" aria-hidden="true" />
                    <span>{{ t('invitations.resend') }}</span>
                  </Button>
                  <Button
                    variant="destructive"
                    size="sm"
                    :disabled="busy"
                    @click="promptRevoke(inv)"
                  >
                    <Trash2 class="h-3.5 w-3.5" aria-hidden="true" />
                    <span>{{ t('invitations.revoke') }}</span>
                  </Button>
                </div>
              </td>
            </tr>
          </tbody>
        </Table>

        <div v-if="lastPage > 1" class="flex items-center justify-between text-sm">
          <span class="text-muted-foreground">
            {{ t('common.pageOf', { page, total: lastPage }) }}
          </span>
          <div class="flex items-center gap-2">
            <Button variant="outline" size="sm" :disabled="page <= 1" @click="goPage(page - 1)">
              <ChevronLeft class="h-4 w-4" aria-hidden="true" />
              <span>{{ t('common.prev') }}</span>
            </Button>
            <Button
              variant="outline"
              size="sm"
              :disabled="page >= lastPage"
              @click="goPage(page + 1)"
            >
              <span>{{ t('common.next') }}</span>
              <ChevronRight class="h-4 w-4" aria-hidden="true" />
            </Button>
          </div>
        </div>
      </template>
    </div>

    <ConfirmActionDialog
      v-model:open="revokeDialogOpen"
      :title="t('invitations.revokeConfirmTitle')"
      :description="t('invitations.revokeConfirmDesc', { email: revokeTarget?.email || '' })"
      :confirm-label="t('invitations.revoke')"
      :loading="busy"
      @confirm="confirmRevoke"
    />
  </PageContainer>
</template>
