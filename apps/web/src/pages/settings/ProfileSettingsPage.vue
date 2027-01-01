<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import PageContainer from '@/components/common/PageContainer.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import FormField from '@/components/common/FormField.vue'
import Card from '@/components/ui/Card.vue'
import CardHeader from '@/components/ui/CardHeader.vue'
import CardTitle from '@/components/ui/CardTitle.vue'
import CardDescription from '@/components/ui/CardDescription.vue'
import CardContent from '@/components/ui/CardContent.vue'
import Input from '@/components/ui/Input.vue'
import PasswordInput from '@/components/ui/PasswordInput.vue'
import Textarea from '@/components/ui/Textarea.vue'
import Select from '@/components/ui/Select.vue'
import Button from '@/components/ui/Button.vue'
import Alert from '@/components/ui/Alert.vue'
import { useAuth } from '@/stores/auth'
import { useToast } from '@/composables/useToast'
import { api, extractFieldErrors, problem } from '@/services/api'
import { validateSecret } from '@/router/guard'

const auth = useAuth()
const { t, locale } = useI18n()
const toast = useToast()

const profileBusy = ref(false)
const profileError = ref('')
const profileFields = ref<Record<string, string>>({})

const passwordBusy = ref(false)
const passwordError = ref('')
const passwordFields = ref<Record<string, string>>({})

async function saveProfile(event: Event) {
  if (profileBusy.value) return
  const values = Object.fromEntries(new FormData(event.target as HTMLFormElement)) as Record<
    string,
    string
  >
  profileError.value = ''
  profileFields.value = {}
  profileBusy.value = true
  try {
    auth.user = (await api.patch('/profile', values)).data.data
    toast.success(t('profilePage.saved'))
  } catch (e) {
    profileFields.value = extractFieldErrors(e)
    profileError.value = problem(e, locale.value)
  } finally {
    profileBusy.value = false
  }
}

async function changePassword(event: Event) {
  if (passwordBusy.value) return
  const form = event.target as HTMLFormElement
  const values = Object.fromEntries(new FormData(form)) as Record<string, string>
  passwordError.value = ''
  passwordFields.value = {}

  const secretErr = validateSecret(values.password || '', values.password_confirmation || '')
  if (secretErr) {
    passwordError.value = secretErr
    passwordFields.value = { password: secretErr }
    return
  }

  passwordBusy.value = true
  try {
    auth.user = (await api.put('/profile/password', values)).data.data
    form.reset()
    toast.success(t('profilePage.passwordUpdated'))
  } catch (e) {
    passwordFields.value = extractFieldErrors(e)
    passwordError.value = problem(e, locale.value)
  } finally {
    passwordBusy.value = false
  }
}
</script>

<template>
  <PageContainer size="narrow">
    <PageHeader
      :eyebrow="t('nav.groups.settings')"
      :title="t('profilePage.title')"
      :description="t('profilePage.description')"
    />

    <div class="space-y-6">
      <!-- Personal Information -->
      <Card>
        <CardHeader>
          <CardTitle>{{ t('profilePage.personalInfo') }}</CardTitle>
          <CardDescription>{{ t('profilePage.personalInfoDesc') }}</CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <Alert v-if="profileError" variant="destructive">{{ profileError }}</Alert>
          <form class="space-y-4" @submit.prevent="saveProfile">
            <FormField :label="t('name')" for-id="profile-name" required :error="profileFields.name">
              <Input
                id="profile-name"
                name="name"
                :model-value="auth.user?.name || ''"
                required
                maxlength="120"
                :error="Boolean(profileFields.name)"
              />
            </FormField>

            <FormField label="Email" for-id="profile-email" :hint="t('profilePage.emailReadonly')">
              <Input id="profile-email" :model-value="auth.user?.email || ''" disabled />
            </FormField>

            <FormField label="Bio" for-id="profile-bio" :error="profileFields.bio">
              <Textarea
                id="profile-bio"
                name="bio"
                :model-value="auth.user?.profile?.bio || ''"
                maxlength="500"
                :error="Boolean(profileFields.bio)"
              />
            </FormField>

            <div class="grid gap-4 sm:grid-cols-2">
              <FormField
                :label="t('appearance.languageLabel')"
                for-id="profile-locale"
                :error="profileFields.locale"
              >
                <Select
                  id="profile-locale"
                  name="locale"
                  :model-value="auth.user?.profile?.locale || 'id-ID'"
                >
                  <option value="id-ID">Indonesia (id-ID)</option>
                  <option value="en-US">English (en-US)</option>
                </Select>
              </FormField>

              <FormField
                :label="t('workspace.timezone')"
                for-id="profile-timezone"
                required
                :error="profileFields.timezone"
              >
                <Input
                  id="profile-timezone"
                  name="timezone"
                  :model-value="auth.user?.profile?.timezone || 'Asia/Jakarta'"
                  required
                />
              </FormField>
            </div>

            <div class="flex justify-end">
              <Button type="submit" :loading="profileBusy">{{ t('save') }}</Button>
            </div>
          </form>
        </CardContent>
      </Card>

      <!-- Password Change -->
      <Card>
        <CardHeader>
          <CardTitle>{{ t('profilePage.securityTitle') }}</CardTitle>
          <CardDescription>{{ t('profilePage.securityDesc') }}</CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <Alert v-if="passwordError" variant="destructive">{{ passwordError }}</Alert>
          <form class="space-y-4" @submit.prevent="changePassword">
            <FormField
              :label="t('profilePage.currentPassword')"
              for-id="current-password"
              required
              :error="passwordFields.current_password"
            >
              <PasswordInput
                id="current-password"
                name="current_password"
                autocomplete="current-password"
                required
                :error="Boolean(passwordFields.current_password)"
              />
            </FormField>

            <FormField
              :label="t('profilePage.newPassword')"
              for-id="new-password"
              required
              :hint="t('auth.passwordHint')"
              :error="passwordFields.password"
            >
              <PasswordInput
                id="new-password"
                name="password"
                autocomplete="new-password"
                required
                minlength="12"
                maxlength="128"
                :error="Boolean(passwordFields.password)"
              />
            </FormField>

            <FormField
              :label="t('auth.confirmPassword')"
              for-id="confirm-new-password"
              required
              :error="passwordFields.password_confirmation"
            >
              <PasswordInput
                id="confirm-new-password"
                name="password_confirmation"
                autocomplete="new-password"
                required
                minlength="12"
                maxlength="128"
                :error="Boolean(passwordFields.password_confirmation)"
              />
            </FormField>

            <div class="flex justify-end">
              <Button type="submit" variant="secondary" :loading="passwordBusy">
                {{ t('profilePage.updatePassword') }}
              </Button>
            </div>
          </form>
        </CardContent>
      </Card>
    </div>
  </PageContainer>
</template>
