<script setup lang="ts">
import StudioLayout from './layouts/StudioLayout.vue'
import PortalLayout from './layouts/PortalLayout.vue'
</script>
<template>
  <StudioLayout v-if="$route.meta.public"><RouterView /></StudioLayout>
  <PortalLayout v-else><RouterView :key="$route.path" /></PortalLayout>
</template>
