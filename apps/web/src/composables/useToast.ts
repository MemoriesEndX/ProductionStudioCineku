import { ref } from 'vue'

export type ToastVariant = 'default' | 'success' | 'warning' | 'destructive' | 'info'

export interface ToastItem {
  id: string
  title: string
  description?: string
  variant: ToastVariant
  duration: number
}

const toasts = ref<ToastItem[]>([])
let counter = 0

export function useToast() {
  function dismiss(id: string) {
    toasts.value = toasts.value.filter((item) => item.id !== id)
  }

  function show(options: {
    title: string
    description?: string
    variant?: ToastVariant
    duration?: number
  }): string {
    const id = `toast-${++counter}`
    const duration = options.duration ?? 4500
    const item: ToastItem = {
      id,
      title: options.title,
      description: options.description,
      variant: options.variant ?? 'default',
      duration,
    }
    toasts.value = [...toasts.value.slice(-4), item]
    if (duration > 0 && typeof window !== 'undefined') {
      window.setTimeout(() => dismiss(id), duration)
    }
    return id
  }

  return {
    toasts,
    show,
    dismiss,
    success: (title: string, description?: string) =>
      show({ title, description, variant: 'success' }),
    error: (title: string, description?: string) =>
      show({ title, description, variant: 'destructive', duration: 6000 }),
    warning: (title: string, description?: string) =>
      show({ title, description, variant: 'warning' }),
    info: (title: string, description?: string) =>
      show({ title, description, variant: 'info' }),
  }
}
