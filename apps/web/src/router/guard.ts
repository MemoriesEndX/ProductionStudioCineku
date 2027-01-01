import type { Account } from '@/stores/auth'
export function destination(path: string, user: Account | null) {
  if (['/login', '/register', '/forgot-password', '/reset-password'].includes(path)) {
    return user ? (user.verified ? '/workspaces' : '/verify-email') : true
  }
  if (!user) return '/login'
  if (!user.verified && path !== '/verify-email') return '/verify-email'
  if (user.verified && path === '/verify-email') return '/workspaces'
  return true
}
export function validateSecret(password: string, confirm: string) {
  if (password.length < 12 || !/[0-9]/.test(password) || !/[a-zA-Z]/.test(password))
    return 'Gunakan minimal 12 karakter dengan huruf dan angka.'
  if (password !== confirm) return 'Konfirmasi kata sandi tidak cocok.'
  return ''
}
