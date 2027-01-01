import axios from 'axios'

export const api = axios.create({
  baseURL: import.meta.env.VITE_API_PATH || '/api/v1',
  timeout: 15000,
  headers: { Accept: 'application/json' },
  withXSRFToken: true,
})

export class ApiError extends Error {
  constructor(
    public status: number,
    public errors: Record<string, string[]> = {},
    public serverMessage?: string,
  ) {
    super('HTTP ' + status)
  }
}

api.interceptors.response.use(
  (r) => r,
  (error) => {
    const status = error.response?.status ?? 0
    if ((status === 401 || status === 419) && error.config?.url !== '/auth/me') {
      window.dispatchEvent(new Event('session-expired'))
    }
    const payload = error.response?.data
    return Promise.reject(
      new ApiError(status, payload?.errors ?? {}, payload?.error?.message ?? payload?.message),
    )
  },
)

export async function csrf() {
  await axios.get('/sanctum/csrf-cookie', { timeout: 10000 })
}

export function extractFieldErrors(error: unknown): Record<string, string> {
  if (!(error instanceof ApiError)) return {}
  const mapped: Record<string, string> = {}
  for (const [field, messages] of Object.entries(error.errors)) {
    if (Array.isArray(messages) && messages.length > 0) {
      mapped[field] = messages[0]
    }
  }
  return mapped
}

export function problem(error: unknown, locale = 'id-ID'): string {
  const isEn = locale === 'en-US'
  if (error instanceof ApiError) {
    const field = Object.values(error.errors).flat()[0]
    if (field) return field
    const messagesId: Record<number, string> = {
      401: 'Silakan masuk kembali.',
      403: 'Akses ditolak. Periksa izin atau kata sandi.',
      404: 'Data atau tautan tidak tersedia.',
      409: 'Data sudah ada atau status telah berubah.',
      419: 'Sesi kedaluwarsa. Muat ulang halaman.',
      422: 'Periksa isian formulir.',
      429: 'Terlalu banyak permintaan. Coba lagi nanti.',
    }
    const messagesEn: Record<number, string> = {
      401: 'Please sign in again.',
      403: 'Access denied. Check your permissions or password.',
      404: 'The requested resource or link is unavailable.',
      409: 'Conflict detected or resource state has changed.',
      419: 'Session expired. Please reload the page.',
      422: 'Please check the form fields.',
      429: 'Too many requests. Please try again later.',
    }
    const map = isEn ? messagesEn : messagesId
    if (map[error.status]) return map[error.status]
    if (error.status >= 500) {
      return isEn
        ? 'Server error occurred. Please try again.'
        : 'Terjadi kesalahan server. Coba lagi nanti.'
    }
  }
  return isEn
    ? 'Service unavailable. Please try again.'
    : 'Layanan tidak tersedia. Coba lagi.'
}
