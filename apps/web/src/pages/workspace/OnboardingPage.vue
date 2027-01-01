<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Plus, ArrowRight, Building2, Mail, Search } from 'lucide-vue-next'
import PageContainer from '@/components/common/PageContainer.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import FormField from '@/components/common/FormField.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import ErrorState from '@/components/common/ErrorState.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import Card from '@/components/ui/Card.vue'
import CardHeader from '@/components/ui/CardHeader.vue'
import CardTitle from '@/components/ui/CardTitle.vue'
import CardDescription from '@/components/ui/CardDescription.vue'
import CardContent from '@/components/ui/CardContent.vue'
import Input from '@/components/ui/Input.vue'
import Textarea from '@/components/ui/Textarea.vue'
import Select from '@/components/ui/Select.vue'
import Button from '@/components/ui/Button.vue'
import Alert from '@/components/ui/Alert.vue'
import Avatar from '@/components/ui/Avatar.vue'
import { useWorkspace } from '@/stores/workspace'
import { api, extractFieldErrors, problem } from '@/services/api'

const route = useRoute()
const router = useRouter()
const studio = useWorkspace()
const { t, locale } = useI18n()

const mode = computed(() => {
  if (route.path === '/workspaces/new') return 'new'
  if (route.path === '/onboarding') return 'onboarding'
  return 'list'
})

const searchQuery = ref('')
const loading = ref(false)
const loadError = ref('')
const busy = ref(false)
const formError = ref('')
const fieldErrors = ref<Record<string, string>>({})

const nameValue = ref('')
const slugValue = ref('')
const slugTouched = ref(false)

function updateSlugFromName(val: string | number | undefined) {
  const str = String(val ?? '')
  nameValue.value = str
  if (!slugTouched.value) {
    slugValue.value = str
      .toLowerCase()
      .trim()
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/^-+|-+$/g, '')
  }
}

const filteredWorkspaces = computed(() => {
  const q = searchQuery.value.trim().toLowerCase()
  if (!q) return studio.list
  return studio.list.filter(
    (w) => w.name.toLowerCase().includes(q) || w.slug.toLowerCase().includes(q),
  )
})

async function loadWorkspaces() {
  if (mode.value === 'new') return
  loading.value = true
  loadError.value = ''
  try {
    await studio.load()
    if (!studio.list.length && mode.value === 'list') {
      await router.replace('/onboarding')
    }
  } catch (e) {
    loadError.value = problem(e, locale.value)
  } finally {
    loading.value = false
  }
}

onMounted(loadWorkspaces)

async function createWorkspace(event: Event) {
  if (busy.value) return
  const values = Object.fromEntries(new FormData(event.target as HTMLFormElement)) as Record<
    string,
    string
  >
  formError.value = ''
  fieldErrors.value = {}
  busy.value = true
  try {
    const { data } = await api.post('/workspaces', values)
    await router.replace('/w/' + data.data.id)
  } catch (e) {
    fieldErrors.value = extractFieldErrors(e)
    formError.value = problem(e, locale.value)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <PageContainer :size="mode === 'list' ? 'default' : 'narrow'">
    <!-- Create Workspace -->
    <template v-if="mode === 'new'">
      <PageHeader
        :eyebrow="t('spaces')"
        :title="t('workspace.createTitle')"
        :description="t('workspace.createSubtitle')"
      />

      <Card>
        <CardContent class="pt-6">
          <Alert v-if="formError" variant="destructive" class="mb-4">{{ formError }}</Alert>
          <form class="space-y-4" @submit.prevent="createWorkspace">
            <FormField
              :label="t('workspace.name')"
              for-id="ws-name"
              required
              :error="fieldErrors.name"
            >
              <Input
                id="ws-name"
                name="name"
                :model-value="nameValue"
                required
                maxlength="120"
                :error="Boolean(fieldErrors.name)"
                @update:model-value="updateSlugFromName"
              />
            </FormField>

            <FormField
              label="Slug"
              for-id="ws-slug"
              required
              :hint="t('workspace.slugHint')"
              :error="fieldErrors.slug"
            >
              <Input
                id="ws-slug"
                name="slug"
                v-model="slugValue"
                required
                maxlength="80"
                :error="Boolean(fieldErrors.slug)"
                @input="slugTouched = true"
              />
            </FormField>

            <FormField
              :label="t('workspace.description')"
              for-id="ws-desc"
              :error="fieldErrors.description"
            >
              <Textarea id="ws-desc" name="description" maxlength="1000" />
            </FormField>

            <div class="grid gap-4 sm:grid-cols-3">
              <FormField :label="t('appearance.languageLabel')" for-id="ws-locale">
                <Select id="ws-locale" name="locale" model-value="id-ID">
                  <option value="id-ID">id-ID</option>
                  <option value="en-US">en-US</option>
                </Select>
              </FormField>

              <FormField :label="t('workspace.timezone')" for-id="ws-tz">
                <Input id="ws-tz" name="timezone" model-value="Asia/Jakarta" required />
              </FormField>

              <FormField :label="t('workspace.currency')" for-id="ws-currency">
                <Input
                  id="ws-currency"
                  name="default_currency"
                  model-value="IDR"
                  maxlength="3"
                  required
                />
              </FormField>
            </div>

            <div class="flex flex-wrap items-center justify-end gap-2 border-t border-border pt-4">
              <Button type="submit" :loading="busy">
                <Plus class="h-4 w-4" aria-hidden="true" />
                <span>{{ t('workspace.createAction') }}</span>
              </Button>
              <RouterLink to="/workspaces">
                <Button type="button" variant="outline">{{ t('common.cancel') }}</Button>
              </RouterLink>
            </div>
          </form>
        </CardContent>
      </Card>
    </template>

    <!-- Onboarding -->
    <template v-else-if="mode === 'onboarding'">
      <PageHeader
        eyebrow="CineKU Studio"
        :title="t('onboarding.title')"
        :description="t('onboarding.subtitle')"
      />

      <div class="space-y-6">
        <Card>
          <CardHeader>
            <CardTitle>{{ t('onboarding.createCardTitle') }}</CardTitle>
            <CardDescription>{{ t('onboarding.createCardDesc') }}</CardDescription>
          </CardHeader>
          <CardContent>
            <RouterLink to="/workspaces/new">
              <Button variant="primary">
                <Plus class="h-4 w-4" aria-hidden="true" />
                <span>{{ t('workspace.createTitle') }}</span>
              </Button>
            </RouterLink>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle class="flex items-center gap-2">
              <Mail class="h-4 w-4 text-primary" aria-hidden="true" />
              <span>{{ t('onboarding.inviteCardTitle') }}</span>
            </CardTitle>
            <CardDescription>{{ t('onboarding.inviteCardDesc') }}</CardDescription>
          </CardHeader>
        </Card>

        <div v-if="studio.list.length" class="space-y-3">
          <h2 class="text-sm font-semibold text-foreground">{{ t('onboarding.existingWorkspaces') }}</h2>
          <div class="grid gap-3 sm:grid-cols-2">
            <RouterLink
              v-for="item in studio.list"
              :key="item.id"
              :to="'/w/' + item.id"
              class="flex items-center justify-between rounded-lg border border-border bg-surface p-4 transition-colors hover:border-primary/50 hover:bg-accent"
            >
              <span class="flex min-w-0 items-center gap-3">
                <Avatar :name="item.name" size="md" />
                <span class="min-w-0">
                  <span class="block truncate font-medium text-foreground">{{ item.name }}</span>
                  <span class="block truncate font-mono text-xs text-muted-foreground">{{ item.slug }}</span>
                </span>
              </span>
              <ArrowRight class="h-4 w-4 shrink-0 text-muted-foreground" aria-hidden="true" />
            </RouterLink>
          </div>
        </div>
      </div>
    </template>

    <!-- Workspace Selection -->
    <template v-else>
      <PageHeader
        :eyebrow="t('nav.groups.workspace')"
        :title="t('workspace.selectTitle')"
        :description="t('workspace.selectSubtitle')"
      >
        <template #actions>
          <RouterLink to="/workspaces/new">
            <Button variant="primary" size="sm">
              <Plus class="h-4 w-4" aria-hidden="true" />
              <span>{{ t('workspace.createTitle') }}</span>
            </Button>
          </RouterLink>
        </template>
      </PageHeader>

      <LoadingState v-if="loading" :rows="3" />
      <ErrorState v-else-if="loadError" :description="loadError" retryable @retry="loadWorkspaces" />
      <template v-else>
        <div class="mb-4 max-w-sm">
          <div class="relative flex items-center">
            <Search class="pointer-events-none absolute left-3 h-4 w-4 text-muted-foreground" aria-hidden="true" />
            <Input
              v-model="searchQuery"
              type="search"
              :placeholder="t('switcher.search')"
              :aria-label="t('switcher.search')"
              class="pl-9"
            />
          </div>
        </div>

        <EmptyState
          v-if="!filteredWorkspaces.length"
          :icon="Building2"
          :title="t('switcher.empty')"
          :description="t('onboarding.createCardDesc')"
        >
          <template #actions>
            <RouterLink to="/workspaces/new">
              <Button variant="primary" size="sm">{{ t('workspace.createTitle') }}</Button>
            </RouterLink>
          </template>
        </EmptyState>

        <div v-else class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
          <RouterLink
            v-for="item in filteredWorkspaces"
            :key="item.id"
            :to="'/w/' + item.id"
            class="group flex items-center justify-between gap-3 rounded-lg border border-border bg-surface p-4 transition-colors hover:border-primary/50 hover:bg-surface-elevated focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
          >
            <span class="flex min-w-0 items-center gap-3">
              <Avatar :name="item.name" size="md" />
              <span class="min-w-0">
                <span class="block truncate text-sm font-semibold text-foreground group-hover:text-primary">
                  {{ item.name }}
                </span>
                <span class="block truncate font-mono text-xs text-muted-foreground">
                  {{ item.slug }}
                </span>
              </span>
            </span>
            <ArrowRight
              class="h-4 w-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5 group-hover:text-primary"
              aria-hidden="true"
            />
          </RouterLink>
        </div>
      </template>
    </template>
  </PageContainer>
</template>
