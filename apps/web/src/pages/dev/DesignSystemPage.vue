<script setup lang="ts">
import { ref } from 'vue'
import { Film, Plus, AlertCircle } from 'lucide-vue-next'
import PageContainer from '@/components/common/PageContainer.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import SectionHeader from '@/components/common/SectionHeader.vue'
import FormField from '@/components/common/FormField.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import ErrorState from '@/components/common/ErrorState.vue'
import LoadingState from '@/components/common/LoadingState.vue'
import StatusBadge from '@/components/common/StatusBadge.vue'
import RoleBadge from '@/components/common/RoleBadge.vue'
import ThemeSwitcher from '@/components/common/ThemeSwitcher.vue'
import LanguageSwitcher from '@/components/common/LanguageSwitcher.vue'
import CinekuLogo from '@/components/brand/CinekuLogo.vue'
import Button from '@/components/ui/Button.vue'
import Input from '@/components/ui/Input.vue'
import PasswordInput from '@/components/ui/PasswordInput.vue'
import Select from '@/components/ui/Select.vue'
import Switch from '@/components/ui/Switch.vue'
import Badge from '@/components/ui/Badge.vue'
import Avatar from '@/components/ui/Avatar.vue'
import Alert from '@/components/ui/Alert.vue'
import Card from '@/components/ui/Card.vue'
import CardHeader from '@/components/ui/CardHeader.vue'
import CardTitle from '@/components/ui/CardTitle.vue'
import CardDescription from '@/components/ui/CardDescription.vue'
import CardContent from '@/components/ui/CardContent.vue'
import Table from '@/components/ui/Table.vue'
import Dialog from '@/components/ui/Dialog.vue'

const demoSwitch = ref(true)
const demoDialog = ref(false)

const tokenSwatches = [
  { name: 'Background', cls: 'bg-background border border-border' },
  { name: 'Surface', cls: 'bg-surface border border-border' },
  { name: 'Elevated', cls: 'bg-surface-elevated border border-border' },
  { name: 'Primary', cls: 'bg-primary text-primary-foreground' },
  { name: 'Success', cls: 'bg-success text-success-foreground' },
  { name: 'Warning', cls: 'bg-warning text-warning-foreground' },
  { name: 'Destructive', cls: 'bg-destructive text-destructive-foreground' },
  { name: 'Info', cls: 'bg-info text-info-foreground' },
]
</script>

<template>
  <PageContainer size="wide">
    <PageHeader
      eyebrow="Development Only · Illustrative Showcase"
      title="CineKU Cinematic Design System"
      description="Live inventory of semantic tokens, typography, controls, feedback states, and responsive layout primitives."
    >
      <template #actions>
        <LanguageSwitcher compact />
        <ThemeSwitcher />
      </template>
    </PageHeader>

    <div class="space-y-10">
      <!-- Brand & Typography -->
      <section class="space-y-4">
        <SectionHeader title="Brand & Typography" description="Inter primary font with system fallback and original CineKU wordmark." />
        <Card>
          <CardContent class="flex flex-wrap items-center justify-between gap-6 pt-6">
            <CinekuLogo subtitle="Production Studio" size="lg" />
            <div class="space-y-1">
              <p class="text-2xl font-semibold tracking-tight">Production Overview</p>
              <p class="text-base font-medium text-foreground">Project Management</p>
              <p class="text-sm text-muted-foreground">Organize your crew, schedule, and production workflow.</p>
            </div>
          </CardContent>
        </Card>
      </section>

      <!-- Color Tokens -->
      <section class="space-y-4">
        <SectionHeader title="Semantic Color Tokens" />
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-8">
          <div v-for="swatch in tokenSwatches" :key="swatch.name" class="space-y-1.5">
            <div class="h-14 rounded-lg" :class="swatch.cls" />
            <p class="text-xs font-medium text-foreground">{{ swatch.name }}</p>
          </div>
        </div>
      </section>

      <!-- Buttons & Badges -->
      <section class="space-y-4">
        <SectionHeader title="Buttons & Badges" />
        <Card>
          <CardContent class="space-y-4 pt-6">
            <div class="flex flex-wrap items-center gap-2.5">
              <Button variant="primary">Primary</Button>
              <Button variant="secondary">Secondary</Button>
              <Button variant="outline">Outline</Button>
              <Button variant="ghost">Ghost</Button>
              <Button variant="destructive">Destructive</Button>
              <Button variant="primary" loading>Loading</Button>
              <Button variant="primary" disabled>Disabled</Button>
              <Button variant="outline" size="icon" aria-label="Add item">
                <Plus class="h-4 w-4" aria-hidden="true" />
              </Button>
            </div>
            <div class="flex flex-wrap items-center gap-2">
              <Badge>Default</Badge>
              <Badge variant="primary">Primary</Badge>
              <StatusBadge status="active" />
              <StatusBadge status="pending" />
              <StatusBadge status="suspended" />
              <RoleBadge name="Owner" owner />
              <Avatar name="Sutradara Indie" size="md" />
            </div>
          </CardContent>
        </Card>
      </section>

      <!-- Forms -->
      <section class="space-y-4">
        <SectionHeader title="Form Controls" />
        <Card>
          <CardHeader>
            <CardTitle>Illustrative Form Layout</CardTitle>
            <CardDescription>Accessible labels, hints, and error states.</CardDescription>
          </CardHeader>
          <CardContent class="grid gap-4 sm:grid-cols-2">
            <FormField label="Studio Name" for-id="ds-name" required hint="Used for workspace URL">
              <Input id="ds-name" model-value="Senja Pictures" />
            </FormField>
            <FormField label="Password" for-id="ds-pass" error="Minimum 12 characters required">
              <PasswordInput id="ds-pass" model-value="short" error />
            </FormField>
            <FormField label="Locale" for-id="ds-locale">
              <Select id="ds-locale" model-value="id-ID">
                <option value="id-ID">id-ID</option>
                <option value="en-US">en-US</option>
              </Select>
            </FormField>
            <div class="flex items-center justify-between rounded-lg border border-border p-3">
              <span class="text-sm font-medium">Allow Invitations</span>
              <Switch v-model="demoSwitch" aria-label="Allow Invitations" />
            </div>
          </CardContent>
        </Card>
      </section>

      <!-- Table & Dialog -->
      <section class="space-y-4">
        <SectionHeader title="Data Table & Dialog">
          <template #actions>
            <Button variant="outline" size="sm" @click="demoDialog = true">Open Dialog</Button>
          </template>
        </SectionHeader>
        <Table>
          <thead class="border-b border-border bg-surface-elevated text-xs uppercase text-muted-foreground">
            <tr>
              <th class="px-4 py-3 font-medium">Role (Illustrative)</th>
              <th class="px-4 py-3 font-medium">Status</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-border">
            <tr>
              <td class="px-4 py-3 font-medium">Director</td>
              <td class="px-4 py-3"><StatusBadge status="active" /></td>
            </tr>
            <tr>
              <td class="px-4 py-3 font-medium">Line Producer</td>
              <td class="px-4 py-3"><StatusBadge status="pending" /></td>
            </tr>
          </tbody>
        </Table>
      </section>

      <!-- Feedback & States -->
      <section class="space-y-4">
        <SectionHeader title="Alerts, Loading, Empty & Error States" />
        <div class="grid gap-4 lg:grid-cols-2">
          <div class="space-y-3">
            <Alert variant="info" title="Information">Design tokens support dark, light, and system themes.</Alert>
            <Alert variant="success" title="Success">Workspace preferences saved.</Alert>
            <Alert variant="destructive" title="Error">
              <span class="inline-flex items-center gap-1.5">
                <AlertCircle class="h-3.5 w-3.5" aria-hidden="true" />
                Validation failed on input field.
              </span>
            </Alert>
            <LoadingState :rows="2" />
          </div>
          <div class="space-y-3">
            <EmptyState :icon="Film" title="Empty State Example" description="Illustrative placeholder for future production lists." />
            <ErrorState description="Illustrative error state with retry action." retryable />
          </div>
        </div>
      </section>
    </div>

    <Dialog v-model:open="demoDialog" title="Illustrative Dialog" description="Focus is trapped and Escape closes this dialog.">
      <div class="flex justify-end gap-2 pt-2">
        <Button variant="outline" @click="demoDialog = false">Close</Button>
      </div>
    </Dialog>
  </PageContainer>
</template>
