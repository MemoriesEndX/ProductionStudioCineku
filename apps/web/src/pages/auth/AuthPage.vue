<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { MailCheck, KeyRound, UserPlus } from 'lucide-vue-next'
import Card from '@/components/ui/Card.vue'
import CardHeader from '@/components/ui/CardHeader.vue'
import CardTitle from '@/components/ui/CardTitle.vue'
import CardDescription from '@/components/ui/CardDescription.vue'
import CardContent from '@/components/ui/CardContent.vue'
import FormField from '@/components/common/FormField.vue'
import Input from '@/components/ui/Input.vue'
import PasswordInput from '@/components/ui/PasswordInput.vue'
import Button from '@/components/ui/Button.vue'
import Alert from '@/components/ui/Alert.vue'
import { useAuth } from '@/stores/auth'
import { api, csrf, extractFieldErrors, problem } from '@/services/api'
import { validateSecret } from '@/router/guard'

type AuthMode =
  | 'login'
  | 'register'
  | 'forgot-password'
  | 'reset-password'
  | 'verify-email'
  | 'accept'

const route = useRoute()
const router = useRouter()
const auth = useAuth()
const { t, locale } = useI18n()

const mode = computed(() => (route.path.split('/').pop() || 'login') as AuthMode)

const hashParams = new URLSearchParams(typeof location !== 'undefined' ? location.hash.slice(1) : '')
if (hashParams.has('token') && typeof history !== 'undefined') {
  history.replaceState(history.state, '', location.pathname)
}

const waiting = ref(false)
const formError = ref('')
const fieldErrors = ref<Record<string, string>>({})
const statusMessage = ref('')

const titleKey = computed(() => {
  const map: Record<AuthMode, string> = {
    login: 'auth.loginTitle',
    register: 'auth.registerTitle',
    'forgot-password': 'auth.forgotTitle',
    'reset-password': 'auth.resetTitle',
    'verify-email': 'auth.verifyTitle',
    accept: 'auth.acceptTitle',
  }
  return map[mode.value] || 'login'
})

const subtitleKey = computed(() => {
  const map: Record<AuthMode, string> = {
    login: 'auth.loginSubtitle',
    register: 'auth.registerSubtitle',
    'forgot-password': 'auth.forgotSubtitle',
    'reset-password': 'auth.resetSubtitle',
    'verify-email': 'auth.verifySubtitle',
    accept: 'auth.acceptSubtitle',
  }
  return map[mode.value] || 'auth.loginSubtitle'
})

const submitLabel = computed(() => {
  const map: Record<AuthMode, string> = {
    login: 'login',
    register: 'register',
    'forgot-password': 'auth.sendResetLink',
    'reset-password': 'reset-password',
    'verify-email': 'auth.resendVerification',
    accept: 'accept',
  }
  return t(map[mode.value] || 'login')
})

async function handleSubmit(event: Event) {
  if (waiting.value) return
  const form = event.target as HTMLFormElement
  const values = Object.fromEntries(new FormData(form)) as Record<string, string>

  formError.value = ''
  fieldErrors.value = {}
  statusMessage.value = ''
  waiting.value = true

  try {
    if (mode.value === 'register' || mode.value === 'reset-password') {
      const secretErr = validateSecret(values.password || '', values.password_confirmation || '')
      if (secretErr) {
        formError.value = secretErr
        fieldErrors.value = { password: secretErr }
        return
      }
    }

    if (mode.value === 'login' || mode.value === 'register') {
      await auth.signIn(mode.value, values)
      await router.replace(auth.user?.verified ? '/workspaces' : '/verify-email')
    } else if (mode.value === 'verify-email') {
      await api.post('/auth/email/resend')
      statusMessage.value = t('auth.verificationResent')
    } else if (mode.value === 'accept') {
      const { data } = await api.post('/invitations/accept', {
        token: hashParams.get('token'),
      })
      await router.replace('/w/' + data.data.id)
    } else if (mode.value === 'forgot-password') {
      await csrf()
      await api.post('/auth/forgot-password', values)
      statusMessage.value = t('auth.forgotSent')
    } else if (mode.value === 'reset-password') {
      await csrf()
      await api.post('/auth/reset-password', {
        ...values,
        token: hashParams.get('token'),
      })
      await router.replace('/login')
    }
  } catch (e) {
    fieldErrors.value = extractFieldErrors(e)
    formError.value = problem(e, locale.value)
  } finally {
    waiting.value = false
  }
}
</script>

<template>
  <Card>
    <CardHeader class="space-y-1.5">
      <CardTitle class="text-xl">{{ t(titleKey) }}</CardTitle>
      <CardDescription>{{ t(subtitleKey) }}</CardDescription>
    </CardHeader>

    <CardContent class="space-y-4">
      <Alert v-if="formError" variant="destructive">
        {{ formError }}
      </Alert>
      <Alert v-if="statusMessage" variant="success">
        {{ statusMessage }}
      </Alert>

      <div
        v-if="mode === 'verify-email'"
        class="flex items-start gap-3 rounded-lg border border-border bg-background p-3.5 text-sm text-muted-foreground"
      >
        <MailCheck class="mt-0.5 h-5 w-5 shrink-0 text-primary" aria-hidden="true" />
        <p>{{ t('auth.verifyHint', { email: auth.user?.email }) }}</p>
      </div>

      <div
        v-if="mode === 'accept'"
        class="flex items-start gap-3 rounded-lg border border-border bg-background p-3.5 text-sm text-muted-foreground"
      >
        <UserPlus class="mt-0.5 h-5 w-5 shrink-0 text-primary" aria-hidden="true" />
        <p>{{ t('auth.acceptHint', { email: auth.user?.email }) }}</p>
      </div>

      <form class="space-y-4" @submit.prevent="handleSubmit">
        <FormField
          v-if="mode === 'register'"
          :label="t('name')"
          for-id="auth-name"
          required
          :error="fieldErrors.name"
        >
          <Input
            id="auth-name"
            name="name"
            autocomplete="name"
            required
            maxlength="120"
            :error="Boolean(fieldErrors.name)"
          />
        </FormField>

        <FormField
          v-if="mode !== 'verify-email' && mode !== 'accept'"
          label="Email"
          for-id="auth-email"
          required
          :error="fieldErrors.email"
        >
          <Input
            id="auth-email"
            type="email"
            name="email"
            autocomplete="email"
            :model-value="mode === 'reset-password' ? hashParams.get('email') || '' : ''"
            required
            maxlength="254"
            :error="Boolean(fieldErrors.email)"
          />
        </FormField>

        <FormField
          v-if="mode === 'login' || mode === 'register' || mode === 'reset-password'"
          :label="t('password')"
          for-id="auth-password"
          required
          :hint="mode !== 'login' ? t('auth.passwordHint') : undefined"
          :error="fieldErrors.password"
        >
          <PasswordInput
            id="auth-password"
            name="password"
            :autocomplete="mode === 'login' ? 'current-password' : 'new-password'"
            required
            :minlength="mode === 'login' ? 1 : 12"
            maxlength="128"
            :error="Boolean(fieldErrors.password)"
          />
        </FormField>

        <FormField
          v-if="mode === 'register' || mode === 'reset-password'"
          :label="t('auth.confirmPassword')"
          for-id="auth-password-confirm"
          required
          :error="fieldErrors.password_confirmation"
        >
          <PasswordInput
            id="auth-password-confirm"
            name="password_confirmation"
            autocomplete="new-password"
            required
            minlength="12"
            maxlength="128"
            :error="Boolean(fieldErrors.password_confirmation)"
          />
        </FormField>

        <Button type="submit" class="w-full" :loading="waiting">
          <KeyRound v-if="mode === 'login'" class="h-4 w-4" aria-hidden="true" />
          <span>{{ submitLabel }}</span>
        </Button>
      </form>

      <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border pt-4 text-xs text-muted-foreground">
        <template v-if="mode === 'login'">
          <RouterLink to="/register" class="font-medium text-primary-text hover:underline">
            {{ t('register') }}
          </RouterLink>
          <RouterLink to="/forgot-password" class="hover:text-foreground hover:underline">
            {{ t('forgot-password') }}
          </RouterLink>
        </template>
        <template v-else-if="mode === 'register' || mode === 'forgot-password' || mode === 'reset-password'">
          <RouterLink to="/login" class="font-medium text-primary-text hover:underline">
            {{ t('auth.backToLogin') }}
          </RouterLink>
        </template>
        <template v-else-if="mode === 'verify-email'">
          <RouterLink to="/workspaces" class="hover:text-foreground hover:underline">
            {{ t('spaces') }}
          </RouterLink>
        </template>
      </div>
    </CardContent>
  </Card>
</template>
