<script setup lang="ts">
import { computed } from 'vue'

const props = defineProps<{
  peaks: number[]
  durationMs?: number | null
  label?: string
}>()

const bars = computed(() => {
  if (!props.peaks || props.peaks.length === 0) return []
  return props.peaks.map((amp, index) => {
    const clamped = Math.max(0.04, Math.min(1, Number.isFinite(amp) ? amp : 0))
    const h = Math.round(clamped * 44)
    return {
      x: index * 4,
      y: Math.round((48 - h) / 2),
      h,
    }
  })
})

const viewBoxWidth = computed(() => Math.max(4, props.peaks.length * 4))
</script>

<template>
  <figure class="w-full" :aria-label="label || 'Audio waveform'">
    <svg
      v-if="bars.length > 0"
      class="h-14 w-full rounded-md bg-[var(--surface-muted)] p-1"
      :viewBox="`0 0 ${viewBoxWidth} 48`"
      preserveAspectRatio="none"
      role="img"
      :aria-label="label || 'Audio waveform visualization'"
    >
      <rect
        v-for="(bar, idx) in bars"
        :key="idx"
        :x="bar.x"
        :y="bar.y"
        width="2.5"
        :height="bar.h"
        rx="1"
        fill="var(--primary)"
      />
    </svg>
    <div v-else class="flex h-14 items-center justify-center rounded-md bg-[var(--surface-muted)] text-xs text-[var(--text-muted)]">
      No waveform data available
    </div>
  </figure>
</template>
