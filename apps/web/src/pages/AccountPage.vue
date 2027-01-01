<script setup lang="ts">
import { ref } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAuth } from '@/stores/auth'
import { api, csrf, problem } from '@/services/api'
import { validateSecret } from '@/router/guard'
const auth = useAuth(),
  router = useRouter(),
  route = useRoute(),
  { t } = useI18n()
const mode = route.path.split('/').pop()!
const fields = new URLSearchParams(location.hash.slice(1))
if (fields.has('token')) history.replaceState(history.state, '', location.pathname)
const waiting = ref(false),
  error = ref(''),
  message = ref(''),
  user = auth.user
const labels: Record<string, string> = { '403': 'denied', profile: 'profile' }
async function submit(event: Event, kind = mode) {
  const form = event.target as HTMLFormElement
  const values = Object.fromEntries(new FormData(form)) as Record<string, string>
  error.value = ''
  message.value = ''
  waiting.value = true
  try {
    if (['register', 'reset-password', 'change'].includes(kind)) {
      error.value = validateSecret(values.password, values.password_confirmation)
      if (error.value) return
    }
    if (kind === 'register' || kind === 'login') {
      await auth.signIn(kind, values)
      await router.replace(auth.user?.verified ? '/workspaces' : '/verify-email')
    } else if (kind === 'verify-email') {
      await api.post('/auth/email/resend')
      message.value = 'Email verifikasi dikirim ulang.'
    } else if (kind === 'accept') {
      const { data } = await api.post('/invitations/accept', { token: fields.get('token') })
      await router.replace('/w/' + data.data.id)
    } else if (kind === 'profile') {
      auth.user = (await api.patch('/profile', values)).data.data
      message.value = 'Profil disimpan.'
    } else if (kind === 'change') {
      auth.user = (await api.put('/profile/password', values)).data.data
      form.reset()
      message.value = 'Kata sandi diperbarui. Sesi lain dicabut.'
    } else {
      await csrf()
      if (kind === 'forgot-password') {
        await api.post('/auth/forgot-password', values)
        message.value = 'Jika akun tersedia, periksa email Anda.'
      } else {
        await api.post('/auth/reset-password', { ...values, token: fields.get('token') })
        await router.replace('/login')
      }
    }
  } catch (e) {
    error.value = problem(e)
  } finally {
    waiting.value = false
  }
}
</script>
<template>
  <small>CineKU / Production Studio</small>
  <h1>{{ t(labels[mode] || mode) }}</h1>
  <p v-if="error" role="alert">{{ error }}</p>
  <p v-if="message" role="status">{{ message }}</p>
  <template v-if="mode === '403'"
    ><p>Workspace tidak tersedia atau izin Anda tidak mencukupi.</p>
    <RouterLink to="/workspaces">Kembali ke workspace</RouterLink></template
  >
  <template v-else>
    <form v-if="mode === 'profile'" @submit.prevent="submit($event)">
      <label>Nama<input name="name" :value="user?.name" required maxlength="120" /></label>
      <label>Bio<textarea name="bio" :value="user?.profile?.bio" maxlength="500" /></label>
      <label
        >Bahasa<select name="locale" :value="user?.profile?.locale || 'id-ID'">
          <option>id-ID</option>
          <option>en-US</option>
        </select></label
      >
      <label
        >Zona waktu<input
          name="timezone"
          :value="user?.profile?.timezone || 'Asia/Jakarta'"
          required
      /></label>
      <button :disabled="waiting">{{ t('save') }}</button>
    </form>
    <form @submit.prevent="submit($event, mode === 'profile' ? 'change' : mode)">
      <template v-if="mode === 'verify-email'"
        ><p>
          Buka tautan verifikasi yang dikirim ke {{ user?.email }} di browser ini. Setelah
          verifikasi, buka kembali tautan undangan bila ada.
        </p></template
      >
      <template v-else-if="mode === 'accept'"
        ><p>Terima undangan sebagai {{ user?.email }}.</p></template
      >
      <template v-else>
        <label v-if="mode === 'register'"
          >{{ t('name') }}<input name="name" autocomplete="name" required maxlength="120"
        /></label>
        <template v-if="mode === 'profile'"
          ><h2>Ubah kata sandi</h2>
          <label
            >Kata sandi sekarang<input
              name="current_password"
              type="password"
              autocomplete="current-password"
              required /></label
        ></template>
        <label v-else
          >Email<input
            type="email"
            name="email"
            autocomplete="email"
            :value="mode === 'reset-password' ? fields.get('email') : ''"
            required
        /></label>
        <label v-if="mode !== 'forgot-password'"
          >{{ t('password')
          }}<input
            name="password"
            type="password"
            required
            maxlength="256"
            :autocomplete="mode === 'login' ? 'current-password' : 'new-password'"
        /></label>
        <template v-if="['register', 'reset-password', 'profile'].includes(mode)">
          <label
            >Konfirmasi kata sandi<input
              type="password"
              name="password_confirmation"
              autocomplete="new-password"
              required
          /></label>
          <span>Minimal 12 karakter, sertakan huruf dan angka.</span>
        </template>
      </template>
      <button :disabled="waiting">
        {{
          waiting
            ? 'Memproses…'
            : mode === 'verify-email'
              ? 'Kirim ulang'
              : mode === 'profile'
                ? 'Ubah kata sandi'
                : mode === 'forgot-password'
                  ? 'Kirim tautan'
                  : t(mode)
        }}
      </button>
    </form>
    <div class="row">
      <RouterLink v-if="mode === 'login'" to="/register">{{ t('register') }}</RouterLink>
      <RouterLink v-if="mode === 'login'" to="/forgot-password">{{
        t('forgot-password')
      }}</RouterLink>
      <RouterLink v-if="!auth.user && mode !== 'login'" to="/login">{{ t('login') }}</RouterLink>
      <RouterLink v-if="mode === 'verify-email'" to="/workspaces" @click.prevent="router.go(0)"
        >Periksa status</RouterLink
      >
    </div>
  </template>
</template>
