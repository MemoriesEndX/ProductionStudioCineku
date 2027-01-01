<script setup lang="ts">
import { useRouter } from 'vue-router'
import { useAuth } from '@/stores/auth'
import { useWorkspace } from '@/stores/workspace'
import { usePermissions } from '@/composables/usePermissions'
import { useI18n } from 'vue-i18n'
import { ref } from 'vue'
import { problem } from '@/services/api'
import { Clapperboard } from 'lucide-vue-next'
const auth = useAuth(),
  studio = useWorkspace(),
  router = useRouter(),
  { can } = usePermissions(),
  { t, locale } = useI18n()
const error = ref('')
async function logout() {
  try {
    await auth.logout()
    await router.replace('/login')
  } catch (e) {
    error.value = problem(e)
  }
}
</script>
<template>
  <div class="portal">
    <header>
      <RouterLink class="brand" to="/"><Clapperboard /> CineKU</RouterLink>
      <nav v-if="auth.user?.verified">
        <RouterLink to="/workspaces">{{ t('spaces') }}</RouterLink
        ><RouterLink to="/settings/profile">{{ t('profile') }}</RouterLink>
      </nav>
      <button class="quiet" @click="locale = locale === 'id-ID' ? 'en-US' : 'id-ID'">
        {{ locale === 'id-ID' ? 'EN' : 'ID' }}
      </button>
      <button v-if="auth.user" class="quiet" @click="logout">{{ t('logout') }}</button>
    </header>
    <main :class="{ narrow: !auth.user?.verified }">
      <p v-if="error" role="alert">{{ error }}</p>
      <nav v-if="studio.current" class="tabs">
        <RouterLink :to="'/w/' + studio.current.id">{{ studio.current.name }}</RouterLink>
        <RouterLink v-if="can('workspace.update')" :to="'/w/' + studio.current.id + '/settings'"
          >Pengaturan</RouterLink
        >
        <RouterLink
          v-if="can('workspace.members.manage')"
          :to="'/w/' + studio.current.id + '/settings/members'"
          >Anggota</RouterLink
        >
        <RouterLink
          v-if="can('workspace.members.manage')"
          :to="'/w/' + studio.current.id + '/settings/invitations'"
          >Undangan</RouterLink
        >
      </nav>
      <slot />
    </main>
  </div>
</template>
<style>
.portal {
  min-height: 100svh;
  background: radial-gradient(ellipse at 65% -30%, #24322b, transparent 60%), #101213;
  color: #f4f4ef;
  color-scheme: dark;
  --accent: #caf18a;
  --line: #373d40;
  line-height: 1.55;
}
.portal header,
.portal nav,
.portal .row,
.portal .brand {
  display: flex;
  align-items: center;
  gap: 1rem;
  flex-wrap: wrap;
}
.portal header {
  padding: 1.15rem 5vw;
  border-bottom: 1px solid var(--line);
}
.portal .brand {
  margin-right: auto;
  font-size: 1.35rem;
  font-weight: 800;
  letter-spacing: -0.045em;
  gap: 0.55rem;
  color: white;
}
.portal .brand svg,
.portal a {
  color: var(--accent);
}
.portal a:hover {
  text-decoration: underline;
}
.portal main {
  margin: auto;
  padding: clamp(2rem, 7vw, 6rem) 1.2rem;
  max-width: 56rem;
}
.portal main.narrow {
  max-width: 30rem;
}
.portal h1 {
  font-size: clamp(1.75rem, 5vw, 2.65rem);
  line-height: 1.15;
  letter-spacing: -0.04em;
  font-weight: 650;
  margin: 0.7rem 0 1.6rem;
}
.portal form,
.portal article {
  display: grid;
  gap: 1rem;
  padding: clamp(1rem, 3vw, 1.65rem);
  border: 1px solid var(--line);
  border-radius: 1rem;
  background: #191c1ef2;
  margin-bottom: 1rem;
  overflow-wrap: anywhere;
}
.portal h2 {
  font-size: 1.15rem;
  font-weight: 650;
}
.portal label {
  display: grid;
  gap: 0.45rem;
  font-size: 0.94rem;
}
.portal input,
.portal select,
.portal textarea {
  min-width: 0;
  width: 100%;
  padding: 0.8rem;
  border: 1px solid #515858;
  background: #101213;
  border-radius: 0.55rem;
}
.portal input[type='checkbox'] {
  width: auto;
  accent-color: var(--accent);
}
.portal button,
.portal .cta {
  padding: 0.7rem 1rem;
  background: var(--accent);
  color: #152011;
  border-radius: 0.6rem;
  font-weight: 650;
}
.portal .quiet {
  color: #e2e7e4;
  background: #292d30;
}
.portal button:disabled {
  opacity: 0.55;
  cursor: wait;
}
.portal p {
  color: #b9c2c0;
  margin: 0.75rem 0;
}
.portal [role='alert'] {
  color: #ffb9a3;
}
.portal .tabs {
  padding-bottom: 1rem;
  margin-bottom: 2rem;
  border-bottom: 1px solid var(--line);
}
.portal .router-link-exact-active {
  color: white;
  text-decoration: underline;
  text-underline-offset: 0.4em;
}
.portal .row {
  justify-content: space-between;
}
.portal small {
  color: #a4b0a8;
  letter-spacing: 0.14em;
  text-transform: uppercase;
}
@media (prefers-reduced-motion: reduce) {
  .portal * {
    transition: none !important;
    animation: none !important;
  }
}
</style>
