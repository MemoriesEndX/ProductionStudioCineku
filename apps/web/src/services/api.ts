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
  ) {
    super('HTTP ' + status)
  }
}
api.interceptors.response.use(
  (r) => r,
  (error) => {
    const status = error.response?.status ?? 0
    if ((status === 401 || status === 419) && error.config?.url !== '/auth/me')
      window.dispatchEvent(new Event('session-expired'))
    return Promise.reject(new ApiError(status, error.response?.data?.errors))
  },
)
export async function csrf() {
  await axios.get('/sanctum/csrf-cookie', { timeout: 10000 })
}
export function problem(error: unknown) {
  if (error instanceof ApiError) {
    const field = Object.values(error.errors).flat()[0]
    if (field) return field
    const messages: Record<number, string> = {
      401: 'Silakan masuk kembali.',
      403: 'Akses ditolak. Periksa izin atau kata sandi.',
      404: 'Data atau tautan tidak tersedia.',
      409: 'Data sudah ada atau status telah berubah.',
      419: 'Sesi kedaluwarsa. Muat ulang halaman.',
      422: 'Periksa isian formulir.',
      429: 'Terlalu banyak permintaan. Coba lagi nanti.',
    }
    if (messages[error.status]) return messages[error.status]
  }
  return 'Layanan tidak tersedia. Coba lagi.'
}
