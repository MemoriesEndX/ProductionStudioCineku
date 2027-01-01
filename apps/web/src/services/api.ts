import axios from 'axios'

export const api = axios.create({
  baseURL: import.meta.env.VITE_API_PATH || '/api/v1',
  timeout: 6000,
  headers: { Accept: 'application/json' },
  withXSRFToken: true,
})
api.interceptors.response.use(
  response => response,
  error => Promise.reject(new Error(error.response?.data?.error?.code ?? 'UNAVAILABLE')),
)
