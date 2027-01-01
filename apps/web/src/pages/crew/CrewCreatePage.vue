<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter, RouterLink } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { ArrowLeft } from 'lucide-vue-next'
import Button from '@/components/ui/Button.vue'
import Input from '@/components/ui/Input.vue'
import Textarea from '@/components/ui/Textarea.vue'
import Card from '@/components/ui/Card.vue'
import Alert from '@/components/ui/Alert.vue'
import PageContainer from '@/components/common/PageContainer.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import { crewApi } from '@/features/crew/services/crewApi'
import { useCrew } from '@/features/crew/stores/crew'
import { useToast } from '@/composables/useToast'
import type { CrewClassification, CrewMemberCandidate } from '@/features/crew/types'

const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const crewStore = useCrew()
const toast = useToast()

const workspaceId = computed(() => String(route.params.workspace))
const candidates = ref<CrewMemberCandidate[]>([])
const submitting = ref(false)
const formError = ref<string | null>(null)

const classification = ref<CrewClassification>('external')
const workspaceMemberId = ref('')
const displayName = ref('')
const professionalName = ref('')
const primaryDepartmentId = ref('')
const primaryPositionId = ref('')
const location = ref('')
const skillsText = ref('')
const bio = ref('')
const professionalEmail = ref('')
const phone = ref('')
const portfolioUrl = ref('')

const filteredPositions = computed(() => {
  if (!primaryDepartmentId.value) return crewStore.positions
  return crewStore.positions.filter((p) => p.department_id === primaryDepartmentId.value)
})

watch(primaryDepartmentId, () => {
  if (primaryPositionId.value && !filteredPositions.value.some((p) => p.id === primaryPositionId.value)) {
    primaryPositionId.value = ''
  }
})

watch(workspaceMemberId, (id) => {
  const m = candidates.value.find((c) => c.workspace_member_id === id)
  if (m && !displayName.value.trim()) {
    displayName.value = m.name ?? ''
  }
})

async function submit() {
  formError.value = null
  submitting.value = true
  try {
    const skills = skillsText.value
      .split(',')
      .map((s) => s.trim())
      .filter(Boolean)

    const created = await crewApi.create(
      workspaceId.value,
      {
        classification: classification.value,
        workspace_member_id: classification.value === 'internal' ? workspaceMemberId.value || null : null,
        display_name: displayName.value.trim(),
        professional_name: professionalName.value.trim() || null,
        primary_department_id: primaryDepartmentId.value || null,
        primary_position_id: primaryPositionId.value || null,
        location: location.value.trim() || null,
        skills,
        bio: bio.value.trim() || null,
        professional_email: professionalEmail.value.trim() || null,
        phone: phone.value.trim() || null,
        portfolio_url: portfolioUrl.value.trim() || null,
      },
      crypto.randomUUID(),
    )
    toast.success(t('crew.toasts.created'))
    await router.push(`/w/${workspaceId.value}/crew/${created.id}`)
  } catch (e: unknown) {
    formError.value = (e as { response?: { data?: { message?: string } } })?.response?.data?.message ?? t('common.errorTitle')
  } finally {
    submitting.value = false
  }
}

onMounted(async () => {
  await crewStore.loadCatalog(workspaceId.value)
  try {
    candidates.value = await crewApi.candidates(workspaceId.value)
  } catch {
    candidates.value = []
  }
})
</script>

<template>
  <PageContainer>
    <div class="mb-2">
      <RouterLink :to="`/w/${workspaceId}/crew`" class="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground">
        <ArrowLeft class="size-4" />
        {{ t('crew.backToDirectory') }}
      </RouterLink>
    </div>

    <PageHeader :eyebrow="t('nav.crew')" :title="t('crew.createTitle')" :description="t('crew.createDesc')" />

    <Card class="max-w-3xl p-6">
      <form class="space-y-5" @submit.prevent="submit">
        <Alert v-if="formError" variant="destructive">{{ formError }}</Alert>

        <div class="grid gap-4 sm:grid-cols-2">
          <div>
            <label for="crew-classification" class="mb-1.5 block text-sm font-medium">{{ t('crew.fields.classification') }}</label>
            <select
              id="crew-classification"
              v-model="classification"
              class="h-10 w-full rounded-md border border-border bg-background px-3 text-sm text-foreground focus-visible:outline-2 focus-visible:outline-ring"
            >
              <option value="external">{{ t('crew.classification.external') }}</option>
              <option value="internal">{{ t('crew.classification.internal') }}</option>
            </select>
          </div>
          <div v-if="classification === 'internal'">
            <label for="crew-member" class="mb-1.5 block text-sm font-medium">{{ t('crew.fields.workspaceMember') }}</label>
            <select
              id="crew-member"
              v-model="workspaceMemberId"
              required
              class="h-10 w-full rounded-md border border-border bg-background px-3 text-sm text-foreground focus-visible:outline-2 focus-visible:outline-ring"
            >
              <option value="">{{ t('crew.selectMember') }}</option>
              <option v-for="m in candidates" :key="m.workspace_member_id" :value="m.workspace_member_id">
                {{ m.name }} ({{ m.email }})
              </option>
            </select>
          </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
          <div>
            <label for="crew-display-name" class="mb-1.5 block text-sm font-medium">{{ t('crew.fields.displayName') }}</label>
            <Input id="crew-display-name" v-model="displayName" required />
          </div>
          <div>
            <label for="crew-prof-name" class="mb-1.5 block text-sm font-medium">{{ t('crew.fields.professionalName') }}</label>
            <Input id="crew-prof-name" v-model="professionalName" />
          </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
          <div>
            <label for="crew-dept" class="mb-1.5 block text-sm font-medium">{{ t('crew.fields.department') }}</label>
            <select
              id="crew-dept"
              v-model="primaryDepartmentId"
              class="h-10 w-full rounded-md border border-border bg-background px-3 text-sm text-foreground focus-visible:outline-2 focus-visible:outline-ring"
            >
              <option value="">{{ t('common.none') }}</option>
              <option v-for="d in crewStore.departments" :key="d.id" :value="d.id">{{ d.name }}</option>
            </select>
          </div>
          <div>
            <label for="crew-pos" class="mb-1.5 block text-sm font-medium">{{ t('crew.fields.position') }}</label>
            <select
              id="crew-pos"
              v-model="primaryPositionId"
              class="h-10 w-full rounded-md border border-border bg-background px-3 text-sm text-foreground focus-visible:outline-2 focus-visible:outline-ring"
            >
              <option value="">{{ t('common.none') }}</option>
              <option v-for="p in filteredPositions" :key="p.id" :value="p.id">{{ p.name }}</option>
            </select>
          </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
          <div>
            <label for="crew-location" class="mb-1.5 block text-sm font-medium">{{ t('crew.fields.location') }}</label>
            <Input id="crew-location" v-model="location" />
          </div>
          <div>
            <label for="crew-skills" class="mb-1.5 block text-sm font-medium">{{ t('crew.fields.skills') }}</label>
            <Input id="crew-skills" v-model="skillsText" :placeholder="t('crew.skillsHint')" />
          </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
          <div>
            <label for="crew-email" class="mb-1.5 block text-sm font-medium">{{ t('crew.fields.email') }}</label>
            <Input id="crew-email" v-model="professionalEmail" type="email" />
          </div>
          <div>
            <label for="crew-phone" class="mb-1.5 block text-sm font-medium">{{ t('crew.fields.phone') }}</label>
            <Input id="crew-phone" v-model="phone" />
          </div>
        </div>

        <div>
          <label for="crew-portfolio" class="mb-1.5 block text-sm font-medium">{{ t('crew.fields.portfolioUrl') }}</label>
          <Input id="crew-portfolio" v-model="portfolioUrl" type="url" placeholder="https://" />
        </div>

        <div>
          <label for="crew-bio" class="mb-1.5 block text-sm font-medium">{{ t('crew.fields.bio') }}</label>
          <Textarea id="crew-bio" v-model="bio" :rows="3" />
        </div>

        <div class="flex items-center justify-end gap-3 pt-2">
          <RouterLink :to="`/w/${workspaceId}/crew`">
            <Button variant="outline" type="button">{{ t('common.cancel') }}</Button>
          </RouterLink>
          <Button type="submit" :disabled="submitting">
            {{ submitting ? t('common.saving') : t('crew.createAction') }}
          </Button>
        </div>
      </form>
    </Card>
  </PageContainer>
</template>
