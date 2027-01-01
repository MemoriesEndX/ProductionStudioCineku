<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import PageContainer from '@/components/common/PageContainer.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import FormField from '@/components/common/FormField.vue'
import ConfirmActionDialog from '@/components/common/ConfirmActionDialog.vue'
import Card from '@/components/ui/Card.vue'
import CardHeader from '@/components/ui/CardHeader.vue'
import CardTitle from '@/components/ui/CardTitle.vue'
import CardDescription from '@/components/ui/CardDescription.vue'
import CardContent from '@/components/ui/CardContent.vue'
import Input from '@/components/ui/Input.vue'
import PasswordInput from '@/components/ui/PasswordInput.vue'
import Textarea from '@/components/ui/Textarea.vue'
import Select from '@/components/ui/Select.vue'
import Switch from '@/components/ui/Switch.vue'
import Button from '@/components/ui/Button.vue'
import Alert from '@/components/ui/Alert.vue'
import { useWorkspace } from '@/stores/workspace'
import { useToast } from '@/composables/useToast'
import { api, extractFieldErrors, problem } from '@/services/api'

interface MemberOption {
  id: string
  name: string
  owner: boolean
  status: string
}

const route = useRoute()
const router = useRouter()
const studio = useWorkspace()
const { t, locale } = useI18n()
const toast = useToast()

const w = computed(() => studio.current)
const baseUrl = computed(() => `/workspaces/${route.params.workspace}`)

const busy = ref(false)
const formError = ref('')
const fieldErrors = ref<Record<string, string>>({})
const allowInvitations = ref(true)

const transferMembers = ref<MemberOption[]>([])
const transferMemberId = ref('')
const transferPassword = ref('')
const transferDialogOpen = ref(false)
const transferBusy = ref(false)

const leaveDialogOpen = ref(false)
const leaveBusy = ref(false)

onMounted(async () => {
  if (w.value) {
    allowInvitations.value = Boolean(w.value.settings?.allow_invitations)
  }
  if (w.value?.owner) {
    try {
      const { data } = await api.get(`${baseUrl.value}/members`)
      transferMembers.value = (data.data as MemberOption[]).filter(
        (m) => !m.owner && m.status === 'active',
      )
    } catch {
      // Non-fatal if members endpoint fails
    }
  }
})

async function saveSettings(event: Event) {
  if (busy.value) return
  const values = Object.fromEntries(new FormData(event.target as HTMLFormElement)) as Record<
    string,
    string
  >
  formError.value = ''
  fieldErrors.value = {}
  busy.value = true
  try {
    const { data } = await api.patch(baseUrl.value, {
      ...values,
      allow_invitations: allowInvitations.value,
    })
    studio.current = data.data
    toast.success(t('workspace.saved'))
  } catch (e) {
    fieldErrors.value = extractFieldErrors(e)
    formError.value = problem(e, locale.value)
  } finally {
    busy.value = false
  }
}

function openTransferConfirm() {
  if (!transferMemberId.value || !transferPassword.value) return
  transferDialogOpen.value = true
}

async function confirmTransfer() {
  if (transferBusy.value) return
  transferBusy.value = true
  formError.value = ''
  try {
    await api.post('/auth/confirm-password', { password: transferPassword.value })
    await api.post(`${baseUrl.value}/transfer-ownership`, { member_id: transferMemberId.value })
    transferDialogOpen.value = false
    toast.success(t('workspace.ownershipTransferred'))
    await router.replace('/workspaces')
  } catch (e) {
    transferDialogOpen.value = false
    formError.value = problem(e, locale.value)
  } finally {
    transferBusy.value = false
  }
}

async function confirmLeave() {
  if (leaveBusy.value) return
  leaveBusy.value = true
  try {
    await api.post(`${baseUrl.value}/leave`)
    leaveDialogOpen.value = false
    toast.success(t('workspace.leftWorkspace'))
    await router.replace('/workspaces')
  } catch (e) {
    leaveDialogOpen.value = false
    formError.value = problem(e, locale.value)
  } finally {
    leaveBusy.value = false
  }
}
</script>

<template>
  <PageContainer v-if="w" size="narrow">
    <PageHeader
      :eyebrow="w.name"
      :title="t('nav.workspaceSettings')"
      :description="t('workspace.settingsDesc')"
    />

    <div class="space-y-6">
      <Alert v-if="formError" variant="destructive">{{ formError }}</Alert>

      <!-- General Settings -->
      <Card>
        <CardHeader>
          <CardTitle>{{ t('workspace.generalTitle') }}</CardTitle>
          <CardDescription>{{ t('workspace.generalDesc') }}</CardDescription>
        </CardHeader>
        <CardContent>
          <form class="space-y-4" @submit.prevent="saveSettings">
            <FormField :label="t('workspace.name')" for-id="edit-ws-name" required :error="fieldErrors.name">
              <Input
                id="edit-ws-name"
                name="name"
                :model-value="w.name"
                required
                maxlength="120"
                :error="Boolean(fieldErrors.name)"
              />
            </FormField>

            <FormField :label="t('workspace.description')" for-id="edit-ws-desc" :error="fieldErrors.description">
              <Textarea
                id="edit-ws-desc"
                name="description"
                :model-value="w.description || ''"
                maxlength="1000"
              />
            </FormField>

            <div class="grid gap-4 sm:grid-cols-3">
              <FormField :label="t('appearance.languageLabel')" for-id="edit-ws-locale">
                <Select id="edit-ws-locale" name="locale" :model-value="w.locale">
                  <option value="id-ID">id-ID</option>
                  <option value="en-US">en-US</option>
                </Select>
              </FormField>

              <FormField :label="t('workspace.timezone')" for-id="edit-ws-tz" required>
                <Input id="edit-ws-tz" name="timezone" :model-value="w.timezone" required />
              </FormField>

              <FormField :label="t('workspace.currency')" for-id="edit-ws-currency" required>
                <Input
                  id="edit-ws-currency"
                  name="default_currency"
                  :model-value="w.default_currency"
                  maxlength="3"
                  required
                />
              </FormField>
            </div>

            <div class="flex items-center justify-between gap-4 rounded-lg border border-border bg-background p-3.5">
              <div>
                <p class="text-sm font-medium text-foreground">{{ t('workspace.allowInvitations') }}</p>
                <p class="text-xs text-muted-foreground">{{ t('workspace.allowInvitationsDesc') }}</p>
              </div>
              <Switch
                v-model="allowInvitations"
                :aria-label="t('workspace.allowInvitations')"
              />
            </div>

            <div class="flex justify-end">
              <Button type="submit" :loading="busy">{{ t('save') }}</Button>
            </div>
          </form>
        </CardContent>
      </Card>

      <!-- Ownership Transfer (Owner only) -->
      <Card v-if="w.owner" class="border-warning/30">
        <CardHeader>
          <CardTitle>{{ t('workspace.transferTitle') }}</CardTitle>
          <CardDescription>{{ t('workspace.transferDesc') }}</CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <FormField :label="t('workspace.selectNewOwner')" for-id="transfer-member">
            <Select id="transfer-member" v-model="transferMemberId">
              <option value="" disabled>{{ t('workspace.chooseMember') }}</option>
              <option v-for="m in transferMembers" :key="m.id" :value="m.id">
                {{ m.name }}
              </option>
            </Select>
          </FormField>

          <FormField :label="t('profilePage.currentPassword')" for-id="transfer-password">
            <PasswordInput
              id="transfer-password"
              v-model="transferPassword"
              autocomplete="current-password"
            />
          </FormField>

          <div class="flex justify-end">
            <Button
              variant="destructive"
              :disabled="!transferMemberId || !transferPassword"
              @click="openTransferConfirm"
            >
              {{ t('workspace.transferAction') }}
            </Button>
          </div>
        </CardContent>
      </Card>

      <!-- Leave Workspace (Non-owner) -->
      <Card v-if="!w.owner" class="border-destructive/30">
        <CardHeader>
          <CardTitle>{{ t('workspace.leaveTitle') }}</CardTitle>
          <CardDescription>{{ t('workspace.leaveDesc') }}</CardDescription>
        </CardHeader>
        <CardContent>
          <Button variant="destructive" @click="leaveDialogOpen = true">
            {{ t('workspace.leaveAction') }}
          </Button>
        </CardContent>
      </Card>
    </div>

    <ConfirmActionDialog
      v-model:open="transferDialogOpen"
      :title="t('workspace.transferConfirmTitle')"
      :description="t('workspace.transferConfirmDesc')"
      :confirm-label="t('workspace.transferAction')"
      :loading="transferBusy"
      @confirm="confirmTransfer"
    />

    <ConfirmActionDialog
      v-model:open="leaveDialogOpen"
      :title="t('workspace.leaveConfirmTitle')"
      :description="t('workspace.leaveConfirmDesc')"
      :confirm-label="t('workspace.leaveAction')"
      :loading="leaveBusy"
      @confirm="confirmLeave"
    />
  </PageContainer>
</template>
