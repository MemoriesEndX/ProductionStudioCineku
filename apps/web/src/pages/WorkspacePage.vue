<script setup lang="ts">
import { ref, onMounted, computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, problem } from '@/services/api'
import { useWorkspace } from '@/stores/workspace'
import { usePermissions } from '@/composables/usePermissions'
interface Role {
  id: string
  name: string
  code: string
  assignable: boolean
}
interface Member {
  id: string
  name: string
  owner: boolean
  status: string
  manageable: boolean
  roles: Role[]
}
interface Invitation {
  id: string
  email: string
  expires_at: string
}
const route = useRoute(),
  router = useRouter(),
  studio = useWorkspace(),
  { can } = usePermissions()
const mode = route.params.workspace
  ? route.path.split('/')[3]
    ? route.path.split('/').pop()!
    : 'home'
  : route.path.slice(1)
const titles: Record<string, string> = {
  workspaces: 'Pilih workspace',
  onboarding: 'Siapkan studio Anda',
  'workspaces/new': 'Buat workspace',
  settings: 'Pengaturan workspace',
  members: 'Anggota',
  invitations: 'Undangan',
}
const w = computed(() => studio.current)
const url = '/workspaces/' + route.params.workspace
const roles = ref<Role[]>([]),
  members = ref<Member[]>([]),
  invitations = ref<Invitation[]>([])
const page = ref(1),
  last = ref(1),
  error = ref(''),
  message = ref(''),
  busy = ref(false)
const selected = ref<Record<string, string[]>>({}),
  transfer = ref('')
async function run(task: () => Promise<void>) {
  if (busy.value) return
  busy.value = true
  error.value = ''
  message.value = ''
  try {
    await task()
  } catch (e) {
    error.value = problem(e)
  } finally {
    busy.value = false
  }
}
async function load() {
  if (mode === 'workspaces' || mode === 'onboarding') {
    await studio.load()
    if (!studio.list.length && mode === 'workspaces') await router.replace('/onboarding')
  }
  if (mode === 'members' || mode === 'invitations') {
    if (can('workspace.roles.manage'))
      roles.value = (await api.get(url + '/roles')).data.data.filter((r: Role) => r.assignable)
    const { data } = await api.get(url + '/' + mode, { params: { page: page.value } })
    last.value = data.meta?.last_page ?? data.last_page
    if (mode === 'members') {
      members.value = data.data
      for (const member of members.value) selected.value[member.id] = member.roles.map((r) => r.id)
    } else invitations.value = data.data
  }
}
onMounted(() => run(load))
function formData(event: Event) {
  return Object.fromEntries(new FormData(event.target as HTMLFormElement)) as Record<string, string>
}
function save(event: Event) {
  const fields = formData(event)
  run(async () => {
    if (mode === 'workspaces/new') {
      const { data } = await api.post('/workspaces', fields)
      await router.replace('/w/' + data.data.id)
    } else if (mode === 'settings') {
      studio.current = (
        await api.patch(url, { ...fields, allow_invitations: fields.allow_invitations === 'on' })
      ).data.data
      message.value = 'Perubahan disimpan.'
    } else if (mode === 'invitations') {
      await api.post(url + '/invitations', fields)
      ;(event.target as HTMLFormElement).reset()
      await load()
      message.value = 'Undangan dikirim.'
    } else if (transfer.value) {
      await api.post('/auth/confirm-password', fields)
      await api.post(url + '/transfer-ownership', { member_id: transfer.value })
      await router.replace('/workspaces')
    }
  })
}
function mutate(method: string, path: string, data?: object, confirmText?: string) {
  if (confirmText && !window.confirm(confirmText)) return
  run(async () => {
    await api.request({ url: url + path, method, data })
    if (path === '/leave') {
      await router.replace('/workspaces')
      return
    }
    await load()
    message.value = 'Perubahan disimpan.'
  })
}
function turn(n: number) {
  page.value += n
  run(load)
}
</script>
<template>
  <small>CineKU / Studio</small>
  <h1>{{ titles[mode] || w?.name }}</h1>
  <p v-if="error" role="alert">{{ error }}</p>
  <p v-if="busy" role="status">Memproses…</p>
  <p v-if="message" role="status">{{ message }}</p>
  <template v-if="mode === 'workspaces' || mode === 'onboarding'">
    <p v-if="!studio.list.length && !busy">
      Buat workspace produksi pertama Anda atau buka tautan undangan dari tim.
    </p>
    <article v-for="item in studio.list" :key="item.id">
      <RouterLink :to="'/w/' + item.id">{{ item.name }} →</RouterLink>
    </article>
    <RouterLink class="cta" to="/workspaces/new">Buat workspace</RouterLink>
  </template>
  <form v-if="mode === 'workspaces/new' || mode === 'settings'" @submit.prevent="save">
    <label>Nama workspace<input name="name" :value="w?.name" required maxlength="120" /></label>
    <label
      >Slug<input
        name="slug"
        :value="w?.slug"
        pattern="[a-z0-9]+(-[a-z0-9]+)*"
        required
        maxlength="80"
        placeholder="studio-film"
    /></label>
    <label>Deskripsi<textarea name="description" :value="w?.description" maxlength="1000" /></label>
    <label
      >Bahasa<select name="locale" :value="w?.locale || 'id-ID'">
        <option>id-ID</option>
        <option>en-US</option>
      </select></label
    >
    <label
      >Zona waktu<input name="timezone" :value="w?.timezone || 'Asia/Jakarta'" required
    /></label>
    <label
      >Mata uang<input
        name="default_currency"
        pattern="[A-Z]{3}"
        :value="w?.default_currency || 'IDR'"
        required
    /></label>
    <template v-if="mode === 'settings'">
      <label
        >Awal pekan (1 = Senin)<input
          name="week_start"
          type="number"
          min="1"
          max="7"
          :value="w?.settings?.week_start || 1"
      /></label>
      <label class="row"
        >Izinkan undangan<input
          type="checkbox"
          name="allow_invitations"
          :checked="w?.settings?.allow_invitations"
      /></label>
    </template>
    <button :disabled="busy">{{ mode === 'settings' ? 'Simpan' : 'Buat workspace' }}</button>
  </form>
  <article v-if="mode === 'home' && w">
    <h2>{{ w.owner ? 'Pemilik workspace' : 'Anggota workspace' }}</h2>
    <p>
      {{ w.description || 'Ruang kerja produksi film' }} · {{ w.timezone }} ·
      {{ w.default_currency }}
    </p>
    <RouterLink to="/workspaces">Ganti workspace</RouterLink>
    <button
      v-if="!w.owner"
      class="quiet"
      @click="mutate('post', '/leave', undefined, 'Keluar dari workspace ini?')"
    >
      Tinggalkan workspace
    </button>
  </article>
  <template v-if="mode === 'members'">
    <article v-for="m in members" :key="m.id">
      <h2>{{ m.name }} · {{ m.status }}</h2>
      <span>{{ m.roles.map((r) => r.name).join(', ') }}</span>
      <template v-if="m.manageable">
        <fieldset v-if="m.status === 'active' && roles.length">
          <legend>Peran anggota</legend>
          <label v-for="r in roles" :key="r.id" class="row"
            >{{ r.name }}<input v-model="selected[m.id]" type="checkbox" :value="r.id"
          /></label>
          <button
            :disabled="busy || !selected[m.id]?.length"
            @click="mutate('put', '/members/' + m.id + '/roles', { roles: selected[m.id] })"
          >
            Simpan peran
          </button>
        </fieldset>
        <div class="row">
          <button
            class="quiet"
            @click="
              mutate('patch', '/members/' + m.id, {
                status: m.status === 'active' ? 'suspended' : 'active',
              })
            "
          >
            {{ m.status === 'active' ? 'Tangguhkan' : 'Aktifkan' }}
          </button>
          <button
            class="quiet"
            @click="mutate('delete', '/members/' + m.id, undefined, 'Hapus akses anggota?')"
          >
            Hapus akses
          </button>
          <button v-if="w?.owner && m.status === 'active'" class="quiet" @click="transfer = m.id">
            Alihkan kepemilikan
          </button>
        </div>
        <form v-if="transfer === m.id" @submit.prevent="save">
          <p>Anda akan menjadi Viewer. {{ m.name }} akan menjadi pemilik.</p>
          <label
            >Konfirmasi kata sandi<input
              type="password"
              name="password"
              autocomplete="current-password"
              required /></label
          ><button :disabled="busy">Konfirmasi transfer</button>
        </form>
      </template>
    </article>
  </template>
  <template v-if="mode === 'invitations'">
    <form v-if="w?.settings?.allow_invitations && roles.length" @submit.prevent="save">
      <label>Email<input type="email" name="email" required /></label>
      <label
        >Peran<select name="role_id" required>
          <option value="">Pilih peran</option>
          <option v-for="r in roles" :key="r.id" :value="r.id">{{ r.name }}</option>
        </select></label
      >
      <button :disabled="busy">Kirim undangan</button>
    </form>
    <p v-if="!busy && !invitations.length">Belum ada undangan aktif.</p>
    <article v-for="i in invitations" :key="i.id">
      <h2>{{ i.email }}</h2>
      <span>Berlaku hingga {{ new Date(i.expires_at).toLocaleString() }}</span>
      <div class="row">
        <button class="quiet" @click="mutate('post', '/invitations/' + i.id + '/resend')">
          Kirim ulang</button
        ><button
          class="quiet"
          @click="mutate('delete', '/invitations/' + i.id, undefined, 'Cabut undangan?')"
        >
          Cabut
        </button>
      </div>
    </article>
  </template>
  <div v-if="last > 1" class="row">
    <button :disabled="busy || page === 1" @click="turn(-1)">Sebelumnya</button>{{ page }} /
    {{ last }}<button :disabled="busy || page === last" @click="turn(1)">Berikutnya</button>
  </div>
</template>
