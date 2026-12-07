import axios, { AxiosError } from 'axios'

/** Halaman login bersama (panel /admin). Setelah login, kembali ke halaman Keuangan yang sedang dibuka. */
export function goToLogin() {
  window.location.assign('/admin/login')
}

// Satu login dengan Sistem Jemaat: sesi cookie Laravel + token CSRF (cookie XSRF-TOKEN), bukan token Bearer.
export const api = axios.create({
  baseURL: '/api/keuangan',
  headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
  withCredentials: true,
  withXSRFToken: true,
})

api.interceptors.response.use(
  (response) => response,
  (error: AxiosError) => {
    // 401 = sesi habis; 419 = token CSRF kedaluwarsa (halaman terlalu lama terbuka).
    if (error.response?.status === 401 || error.response?.status === 419) goToLogin()
    return Promise.reject(error)
  },
)

/** Unduh file dari endpoint ber-auth (ekspor Excel, lampiran) lalu simpan / buka di tab baru. */
export async function downloadFile(url: string, filename: string, params?: Record<string, unknown>, openInTab = false) {
  const res = await api.get<Blob>(url, { params, responseType: 'blob' })
  const href = URL.createObjectURL(res.data)
  if (openInTab) {
    window.open(href, '_blank', 'noopener')
  } else {
    const a = document.createElement('a')
    a.href = href
    a.download = filename
    a.click()
  }
  setTimeout(() => URL.revokeObjectURL(href), 60_000)
}

type LaravelError = { message?: string; errors?: Record<string, string[]> }

/** Ambil pesan error yang ramah dari respons Laravel. */
export function errorMessage(error: unknown, fallback = 'Terjadi kesalahan.'): string {
  if (error instanceof AxiosError) {
    const data = error.response?.data as LaravelError | undefined
    const firstFieldError = data?.errors ? Object.values(data.errors)[0]?.[0] : undefined
    return firstFieldError ?? data?.message ?? fallback
  }
  return fallback
}

/** Error validasi per field (422) untuk ditampilkan di form. */
export function fieldErrors(error: unknown): Record<string, string> {
  if (error instanceof AxiosError && error.response?.status === 422) {
    const errors = (error.response.data as LaravelError).errors ?? {}
    return Object.fromEntries(Object.entries(errors).map(([k, v]) => [k, v[0]]))
  }
  return {}
}
