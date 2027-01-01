<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import StudioLayout from './layouts/StudioLayout.vue'
import AuthLayout from './layouts/AuthLayout.vue'
import AppShellLayout from './layouts/AppShellLayout.vue'

const route = useRoute()
const layout = computed(() => {
  if (!route.matched.length) return null
  if (route.meta.layout === 'auth') return AuthLayout
  if (route.meta.public || route.meta.layout === 'public') return StudioLayout
  return AppShellLayout
})
</script>

<template>
  <component :is="layout" v-if="layout">
    <RouterView :key="$route.path" />
  </component>
</template>
