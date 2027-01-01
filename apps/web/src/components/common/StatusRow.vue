<script setup lang="ts">
defineProps<{ name: string }>()
</script>

<template>
  <div class="flex flex-wrap items-center justify-between gap-2 border-b py-5">
    <dt>{{ name }}</dt>
    <dd class="font-mono text-sm"><slot /></dd>
  </div>
</template>
