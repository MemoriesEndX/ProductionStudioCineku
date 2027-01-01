import { useWorkspace } from '@/stores/workspace'
export function usePermissions() {
  const studio = useWorkspace()
  const can = (key: string) => studio.current?.permissions.includes(key) ?? false
  return {
    can,
    canAny: (...keys: string[]) => keys.some(can),
    canAll: (...keys: string[]) => keys.every(can),
  }
}
