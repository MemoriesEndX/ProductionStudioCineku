import { createApp } from 'vue'
import { createPinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import App from './App.vue'
import router from './router'
import id from './locales/id-ID.json'
import en from './locales/en-US.json'
import './assets/main.css'

const savedLocale =
  typeof localStorage !== 'undefined' ? localStorage.getItem('cineku:locale') : null

const i18n = createI18n({
  legacy: false,
  locale:
    savedLocale === 'id-ID' || savedLocale === 'en-US'
      ? savedLocale
      : import.meta.env.VITE_LOCALE || 'id-ID',
  fallbackLocale: 'en-US',
  messages: { 'id-ID': id, 'en-US': en },
})

createApp(App).use(createPinia()).use(router).use(i18n).mount('#app')

import { useAuth } from './stores/auth'
window.addEventListener('session-expired', () => {
  useAuth().clear()
  void router.replace('/login')
})
