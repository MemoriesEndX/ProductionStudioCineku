<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Trash2, UserPlus, Users } from 'lucide-vue-next'
import ProjectShellLayout from '@/features/projects/components/ProjectShellLayout.vue'
import Card from '@/components/ui/Card.vue'
import CardContent from '@/components/ui/CardContent.vue'
import Button from '@/components/ui/Button.vue'
import Avatar from '@/components/ui/Avatar.vue'
import Select from '@/components/ui/Select.vue'
import Dialog from '@/components/ui/Dialog.vue'
import FormField from '@/components/common/FormField.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import PermissionGate from '@/components/common/PermissionGate.vue'
import ConfirmActionDialog from '@/components/common/ConfirmActionDialog.vue'
import { projectApi } from '@/features/projects/services/projectApi'
import {
  PROJECT_RESPONSIBILITIES,
  type ProjectCandidate,
  type ProjectMember,
  type ProjectResponsibility,
} from '@/features/projects/types'
import { usePermissions } from '@/composables/usePermissions'
import { useToast } from '@/composables/useToast'
import { problem } from '@/services/api'

const route = useRoute()
const { t, locale } = useI18n()
const toast = useToast()
const { can } = usePermissions()

const workspaceId = computed(() => String(route.params.workspace))
const projectId = computed(() => String(route.params.project))

const members = ref<ProjectMember[]>([])
const candidates = ref<ProjectCandidate[]>([])
const loading = ref(true)
const dialogOpen = ref(false)
const saving = ref(false)
const removeTarget = ref<ProjectMember | null>(null)

const form = reactive({
  workspace_member_id: '',
  responsibility: 'member' as ProjectResponsibility,
})

async function loadMembers() {
  loading.value = true
  try {
    const res = await projectApi.listMembers(workspaceId.value, projectId.value)
    members.value = res.data
    if (can('projects.update')) {
      candidates.value = await projectApi.listCandidates(workspaceId.value, projectId.value)
    }
  } finally {
    loading.value = false
  }
}

onMounted(loadMembers)
watch([workspaceId, projectId], loadMembers)

function openAssign() {
  form.workspace_member_id = candidates.value[0]?.workspace_member_id ?? ''
  form.responsibility = 'member'
  dialogOpen.value = true
}

async function assignMember() {
  if (!form.workspace_member_id) return
  saving.value = true
  try {
    await projectApi.addMember(workspaceId.value, projectId.value, {
      workspace_member_id: form.workspace_member_id,
      responsibility: form.responsibility,
    })
    dialogOpen.value = false
    toast.success(t('projects.members.addedToast'))
    await loadMembers()
  } catch (err) {
    toast.error(problem(err, locale.value))
  } finally {
    saving.value = false
  }
}

async function changeResponsibility(member: ProjectMember, responsibility: ProjectResponsibility) {
  try {
    await projectApi.updateMember(workspaceId.value, projectId.value, member.id, { responsibility })
    toast.success(t('projects.members.updatedToast'))
    await loadMembers()
  } catch (err) {
    toast.error(problem(err, locale.value))
  }
}

async function confirmRemove() {
  if (!removeTarget.value) return
  try {
    await projectApi.removeMember(workspaceId.value, projectId.value, removeTarget.value.id)
    removeTarget.value = null
    toast.success(t('projects.members.removedToast'))
    await loadMembers()
  } catch (err) {
    toast.error(problem(err, locale.value))
  }
}
</script>

<template>
  <ProjectShellLayout v-slot="{ project }">
    <div class="space-y-4">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 class="text-lg font-semibold text-foreground">{{ t('projects.members.title') }}</h2>
          <p class="text-xs text-muted-foreground">{{ t('projects.members.subtitle') }}</p>
        </div>
        <PermissionGate v-if="!project.archived_at" permission="projects.update">
          <Button size="sm" :disabled="candidates.length === 0" @click="openAssign">
            <UserPlus class="h-4 w-4" aria-hidden="true" />
            <span>{{ t('projects.members.assignAction') }}</span>
          </Button>
        </PermissionGate>
      </div>

      <LoadingState v-if="loading" :label="t('common.loading')" />

      <EmptyState
        v-else-if="members.length === 0"
        :icon="Users"
        :title="t('projects.members.emptyTitle')"
        :description="t('projects.members.emptyDesc')"
      />

      <Card v-else>
        <CardContent class="divide-y divide-border p-0">
          <div
            v-for="m in members"
            :key="m.id"
            class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between"
          >
            <div class="flex items-center gap-3">
              <Avatar :name="m.user?.name || '?'" size="md" />
              <div>
                <p class="font-medium text-foreground">{{ m.user?.name || '—' }}</p>
                <p class="text-xs text-muted-foreground">{{ m.user?.email }}</p>
              </div>
            </div>

            <div class="flex items-center gap-2">
              <PermissionGate v-if="!project.archived_at" permission="projects.update">
                <Select
                  :model-value="m.responsibility"
                  class="w-40"
                  :aria-label="t('projects.members.responsibility')"
                  @update:model-value="
                    (val) => changeResponsibility(m, val as ProjectResponsibility)
                  "
                >
                  <option v-for="resp in PROJECT_RESPONSIBILITIES" :key="resp" :value="resp">
                    {{ t(`projects.responsibility.${resp}`) }}
                  </option>
                </Select>
                <Button
                  variant="outline"
                  size="sm"
                  :aria-label="t('projects.members.removeAction')"
                  @click="removeTarget = m"
                >
                  <Trash2 class="h-3.5 w-3.5 text-destructive" aria-hidden="true" />
                </Button>
              </PermissionGate>
              <span
                v-if="!can('projects.update') || project.archived_at"
                class="rounded-full border border-border px-2.5 py-0.5 text-xs font-medium"
              >
                {{ t(`projects.responsibility.${m.responsibility}`) }}
              </span>
            </div>
          </div>
        </CardContent>
      </Card>
    </div>

    <Dialog v-model:open="dialogOpen" :title="t('projects.members.assignAction')">
      <form class="space-y-4" @submit.prevent="assignMember">
        <FormField id="pm-member" :label="t('projects.members.selectCandidate')" required>
          <Select id="pm-member" v-model="form.workspace_member_id" required>
            <option v-for="c in candidates" :key="c.workspace_member_id" :value="c.workspace_member_id">
              {{ c.name }} ({{ c.email }})
            </option>
          </Select>
        </FormField>
        <FormField id="pm-resp" :label="t('projects.members.responsibility')" required>
          <Select id="pm-resp" v-model="form.responsibility" required>
            <option v-for="resp in PROJECT_RESPONSIBILITIES" :key="resp" :value="resp">
              {{ t(`projects.responsibility.${resp}`) }}
            </option>
          </Select>
        </FormField>
        <div class="flex justify-end gap-2">
          <Button type="button" variant="outline" @click="dialogOpen = false">
            {{ t('common.cancel') }}
          </Button>
          <Button type="submit" :disabled="saving">
            {{ saving ? t('common.saving') : t('common.save') }}
          </Button>
        </div>
      </form>
    </Dialog>

    <ConfirmActionDialog
      :open="Boolean(removeTarget)"
      :title="t('projects.members.removeTitle')"
      :description="t('projects.members.removeDesc')"
      :confirm-label="t('projects.members.removeAction')"
      destructive
      @update:open="(v) => !v && (removeTarget = null)"
      @confirm="confirmRemove"
    />
  </ProjectShellLayout>
</template>
