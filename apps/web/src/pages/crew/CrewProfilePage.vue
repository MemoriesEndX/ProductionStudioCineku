<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute, RouterLink } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { ArrowLeft, Archive, RotateCcw, Plus, Trash2 } from 'lucide-vue-next'
import Button from '@/components/ui/Button.vue'
import Badge from '@/components/ui/Badge.vue'
import Card from '@/components/ui/Card.vue'
import Input from '@/components/ui/Input.vue'
import PageContainer from '@/components/common/PageContainer.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import ErrorState from '@/components/common/ErrorState.vue'
import PermissionGate from '@/components/common/PermissionGate.vue'
import ConfirmActionDialog from '@/components/common/ConfirmActionDialog.vue'
import { crewApi } from '@/features/crew/services/crewApi'
import { usePermissions } from '@/composables/usePermissions'
import { useToast } from '@/composables/useToast'
import { availabilityBadgeVariant, crewInitials, formatMoney, rateUnitLabelKey } from '@/features/crew/utils/crewHelpers'
import type { AvailabilityStatus, CrewAvailability, CrewProfile, CrewRate, RateUnit } from '@/features/crew/types'

const route = useRoute()
const { t, locale } = useI18n()
const { can } = usePermissions()
const toast = useToast()

const workspaceId = computed(() => String(route.params.workspace))
const crewId = computed(() => String(route.params.crew))

const crew = ref<CrewProfile | null>(null)
const availability = ref<CrewAvailability[]>([])
const rates = ref<CrewRate[]>([])
const loading = ref(true)
const error = ref<string | null>(null)
const archiveOpen = ref(false)

const avStart = ref('')
const avEnd = ref('')
const avStatus = ref<AvailabilityStatus>('unavailable')
const avReason = ref('')

const rateAmount = ref('')
const rateCurrency = ref('IDR')
const rateUnit = ref<RateUnit>('day')
const rateFrom = ref(new Date().toISOString().slice(0, 10))

async function load() {
  loading.value = true
  error.value = null
  try {
    crew.value = await crewApi.get(workspaceId.value, crewId.value)
    availability.value = await crewApi.listAvailability(workspaceId.value, crewId.value)
    if (can('crew.rates.view')) {
      rates.value = await crewApi.listRates(workspaceId.value, crewId.value)
    }
  } catch (e: unknown) {
    error.value = (e as { response?: { data?: { message?: string } } })?.response?.data?.message ?? t('common.errorTitle')
  } finally {
    loading.value = false
  }
}

async function addAvailability() {
  if (!avStart.value || !avEnd.value) return
  try {
    await crewApi.createAvailability(workspaceId.value, crewId.value, {
      start_date: avStart.value,
      end_date: avEnd.value,
      status: avStatus.value,
      reason: avReason.value.trim() || null,
    })
    avStart.value = ''
    avEnd.value = ''
    avReason.value = ''
    toast.success(t('crew.toasts.availabilityAdded'))
    availability.value = await crewApi.listAvailability(workspaceId.value, crewId.value)
  } catch (e: unknown) {
    toast.error((e as { response?: { data?: { message?: string } } })?.response?.data?.message ?? t('common.errorTitle'))
  }
}

async function removeAvailability(id: string) {
  await crewApi.deleteAvailability(workspaceId.value, crewId.value, id)
  availability.value = availability.value.filter((a) => a.id !== id)
}

async function addRate() {
  if (!rateAmount.value || !rateFrom.value) return
  try {
    await crewApi.createRate(workspaceId.value, crewId.value, {
      amount: Number(rateAmount.value),
      currency: rateCurrency.value,
      rate_unit: rateUnit.value,
      effective_from: rateFrom.value,
    })
    rateAmount.value = ''
    toast.success(t('crew.toasts.rateAdded'))
    rates.value = await crewApi.listRates(workspaceId.value, crewId.value)
  } catch (e: unknown) {
    toast.error((e as { response?: { data?: { message?: string } } })?.response?.data?.message ?? t('common.errorTitle'))
  }
}

async function confirmArchiveToggle() {
  if (!crew.value) return
  if (crew.value.archived_at) {
    crew.value = await crewApi.restore(workspaceId.value, crew.value.id)
    toast.success(t('crew.toasts.restored'))
  } else {
    crew.value = await crewApi.archive(workspaceId.value, crew.value.id)
    toast.success(t('crew.toasts.archived'))
  }
  archiveOpen.value = false
}

onMounted(load)
</script>

<template>
  <PageContainer>
    <div class="mb-2">
      <RouterLink :to="`/w/${workspaceId}/crew`" class="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground">
        <ArrowLeft class="size-4" />
        {{ t('crew.backToDirectory') }}
      </RouterLink>
    </div>

    <LoadingState v-if="loading" />
    <ErrorState v-else-if="error" :description="error" @retry="load" />
    <template v-else-if="crew">
      <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="flex items-center gap-4">
          <div class="flex size-14 items-center justify-center rounded-xl bg-primary/15 text-lg font-semibold text-primary-text">
            {{ crewInitials(crew.display_name) }}
          </div>
          <div>
            <div class="flex flex-wrap items-center gap-2">
              <h1 class="text-2xl font-semibold text-foreground">{{ crew.display_name }}</h1>
              <Badge :variant="crew.classification === 'internal' ? 'primary' : 'default'">
                {{ t(`crew.classification.${crew.classification}`) }}
              </Badge>
              <Badge v-if="crew.archived_at" variant="destructive">{{ t('crew.archivedBadge') }}</Badge>
            </div>
            <p class="mt-1 text-sm text-muted-foreground">
              {{ crew.primary_position?.name || t('crew.noPosition') }}
              <span v-if="crew.primary_department"> · {{ crew.primary_department.name }}</span>
              <span v-if="crew.location"> · {{ crew.location }}</span>
            </p>
          </div>
        </div>
        <PermissionGate permission="crew.manage">
          <Button :variant="crew.archived_at ? 'primary' : 'outline'" @click="archiveOpen = true">
            <RotateCcw v-if="crew.archived_at" class="size-4" />
            <Archive v-else class="size-4" />
            {{ crew.archived_at ? t('crew.actions.restore') : t('crew.actions.archive') }}
          </Button>
        </PermissionGate>
      </div>

      <div class="grid gap-6 lg:grid-cols-2">
        <Card class="p-5 space-y-4">
          <h2 class="text-base font-semibold">{{ t('crew.profileOverview') }}</h2>
          <p v-if="crew.bio" class="text-sm text-muted-foreground whitespace-pre-line">{{ crew.bio }}</p>
          <p v-else class="text-sm text-muted-foreground">{{ t('crew.noBio') }}</p>
          <div v-if="crew.skills.length" class="flex flex-wrap gap-1.5">
            <Badge v-for="skill in crew.skills" :key="skill" variant="outline">{{ skill }}</Badge>
          </div>
          <div v-if="crew.can_view_contacts" class="border-t border-border pt-3 text-sm space-y-1">
            <p class="font-medium text-foreground">{{ t('crew.contactsHeading') }}</p>
            <p class="text-muted-foreground">{{ t('crew.fields.email') }}: {{ crew.professional_email || '—' }}</p>
            <p class="text-muted-foreground">{{ t('crew.fields.phone') }}: {{ crew.phone || '—' }}</p>
          </div>
        </Card>

        <Card class="p-5 space-y-4">
          <h2 class="text-base font-semibold">{{ t('crew.availabilityTitle') }}</h2>
          <p class="text-xs text-muted-foreground">{{ t('crew.availabilityHint') }}</p>
          <PermissionGate permission="crew.manage">
            <form class="grid gap-2 sm:grid-cols-4" @submit.prevent="addAvailability">
              <Input v-model="avStart" type="date" :aria-label="t('crew.fields.startDate')" required />
              <Input v-model="avEnd" type="date" :aria-label="t('crew.fields.endDate')" required />
              <select v-model="avStatus" :aria-label="t('crew.fields.status')" class="h-10 rounded-md border border-border bg-background px-2 text-sm">
                <option value="available">{{ t('crew.availability.available') }}</option>
                <option value="tentative">{{ t('crew.availability.tentative') }}</option>
                <option value="unavailable">{{ t('crew.availability.unavailable') }}</option>
              </select>
              <Button type="submit" size="sm">
                <Plus class="size-4" />
                {{ t('common.save') }}
              </Button>
            </form>
          </PermissionGate>
          <ul v-if="availability.length" class="divide-y divide-border text-sm">
            <li v-for="item in availability" :key="item.id" class="flex items-center justify-between py-2.5">
              <div>
                <Badge :variant="availabilityBadgeVariant(item.status)" class="mr-2">
                  {{ t(`crew.availability.${item.status}`) }}
                </Badge>
                <span>{{ item.start_date }} → {{ item.end_date }}</span>
              </div>
              <PermissionGate permission="crew.manage">
                <Button variant="ghost" size="sm" :aria-label="t('common.delete')" @click="removeAvailability(item.id)">
                  <Trash2 class="size-4 text-destructive" />
                </Button>
              </PermissionGate>
            </li>
          </ul>
          <p v-else class="text-sm text-muted-foreground">{{ t('crew.availabilityUnknown') }}</p>
        </Card>

        <PermissionGate permission="crew.rates.view">
          <Card class="p-5 space-y-4 lg:col-span-2">
            <h2 class="text-base font-semibold">{{ t('crew.ratesTitle') }}</h2>
            <PermissionGate permission="crew.rates.manage">
              <form class="grid gap-2 sm:grid-cols-5" @submit.prevent="addRate">
                <Input v-model="rateAmount" type="number" min="0" step="0.01" :placeholder="t('crew.fields.amount')" required />
                <Input v-model="rateCurrency" maxlength="3" :aria-label="t('crew.fields.currency')" required />
                <select v-model="rateUnit" :aria-label="t('crew.fields.rateUnit')" class="h-10 rounded-md border border-border bg-background px-2 text-sm">
                  <option value="hour">{{ t('crew.rateUnits.hour') }}</option>
                  <option value="day">{{ t('crew.rateUnits.day') }}</option>
                  <option value="week">{{ t('crew.rateUnits.week') }}</option>
                  <option value="project">{{ t('crew.rateUnits.project') }}</option>
                </select>
                <Input v-model="rateFrom" type="date" :aria-label="t('crew.fields.effectiveFrom')" required />
                <Button type="submit" size="sm">{{ t('crew.addRate') }}</Button>
              </form>
            </PermissionGate>
            <ul v-if="rates.length" class="divide-y divide-border text-sm">
              <li v-for="rate in rates" :key="rate.id" class="flex flex-wrap items-center justify-between gap-2 py-2.5">
                <span class="font-medium text-foreground">
                  {{ formatMoney(rate.amount, rate.currency, locale) }} / {{ t(rateUnitLabelKey(rate.rate_unit)) }}
                </span>
                <span class="text-xs text-muted-foreground">{{ rate.effective_from }}</span>
              </li>
            </ul>
            <p v-else class="text-sm text-muted-foreground">{{ t('crew.noRates') }}</p>
          </Card>
        </PermissionGate>
      </div>

      <ConfirmActionDialog
        v-model:open="archiveOpen"
        :title="crew.archived_at ? t('crew.restoreConfirmTitle') : t('crew.archiveConfirmTitle')"
        :description="crew.archived_at ? t('crew.restoreConfirmDesc') : t('crew.archiveConfirmDesc')"
        :confirm-label="crew.archived_at ? t('crew.actions.restore') : t('crew.actions.archive')"
        @confirm="confirmArchiveToggle"
      />
    </template>
  </PageContainer>
</template>
