<script setup lang="ts">
import {
  TooltipContent,
  TooltipPortal,
  TooltipProvider,
  TooltipRoot,
  TooltipTrigger,
} from 'reka-ui'

withDefaults(
  defineProps<{
    content: string
    side?: 'top' | 'right' | 'bottom' | 'left'
    disabled?: boolean
  }>(),
  {
    side: 'right',
    disabled: false,
  },
)
</script>

<template>
  <TooltipProvider :delay-duration="250">
    <TooltipRoot :disabled="disabled">
      <TooltipTrigger as-child>
        <slot />
      </TooltipTrigger>
      <TooltipPortal>
        <TooltipContent
          v-if="!disabled"
          :side="side"
          :side-offset="8"
          class="z-[45] rounded-md border border-border bg-surface-elevated px-2.5 py-1 text-xs font-medium text-foreground shadow-md"
        >
          {{ content }}
        </TooltipContent>
      </TooltipPortal>
    </TooltipRoot>
  </TooltipProvider>
</template>
