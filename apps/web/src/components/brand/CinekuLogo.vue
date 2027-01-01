<script setup lang="ts">
withDefaults(
  defineProps<{
    compact?: boolean
    subtitle?: string
    size?: 'sm' | 'md' | 'lg'
  }>(),
  {
    compact: false,
    subtitle: undefined,
    size: 'md',
  },
)
</script>

<template>
  <span class="inline-flex items-center gap-2.5 select-none">
    <span
      class="inline-flex shrink-0 items-center justify-center rounded-md border border-border bg-surface-elevated text-primary-text shadow-sm"
      :class="{
        'h-7 w-7': size === 'sm',
        'h-8 w-8': size === 'md',
        'h-10 w-10 rounded-lg': size === 'lg',
      }"
      aria-hidden="true"
    >
      <svg
        viewBox="0 0 24 24"
        fill="none"
        class="h-4/6 w-4/6"
        xmlns="http://www.w3.org/2000/svg"
      >
        <rect x="3" y="6" width="18" height="14" rx="2.5" stroke="currentColor" stroke-width="1.9" />
        <path d="M3 10H21" stroke="currentColor" stroke-width="1.75" />
        <path
          d="M7.5 6L9.5 10M13.5 6L15.5 10"
          stroke="currentColor"
          stroke-width="1.75"
          stroke-linecap="round"
        />
        <path d="M10.5 12.75L15 15L10.5 17.25V12.75Z" fill="currentColor" />
      </svg>
    </span>
    <span v-if="!compact" class="flex flex-col leading-none">
      <span
        class="font-semibold tracking-tight text-foreground"
        :class="{
          'text-sm': size === 'sm',
          'text-base': size === 'md',
          'text-xl': size === 'lg',
        }"
      >
        Cine<span class="text-primary-text">KU</span>
      </span>
      <span
        v-if="subtitle"
        class="mt-0.5 text-[10px] font-medium tracking-[0.16em] text-muted-foreground uppercase"
      >
        {{ subtitle }}
      </span>
    </span>
  </span>
</template>
