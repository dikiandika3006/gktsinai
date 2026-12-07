import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react'
import { api, goToLogin } from '@/lib/api'
import type { Module, PermissionLevel, Role, User } from '@/types'

interface AuthContextValue {
  user: User | null
  loading: boolean
  logout: () => Promise<void>
  hasRole: (...roles: Role[]) => boolean
  /** Hak akses modul sesuai menu Hak Akses (admin selalu penuh). */
  can: (module: Module, level?: Exclude<PermissionLevel, 'none'>) => boolean
}

const RANK: Record<PermissionLevel, number> = { none: 0, view: 1, manage: 2 }

const AuthContext = createContext<AuthContextValue | null>(null)

/** Login bersama lewat /admin (Sistem Jemaat); di sini hanya membaca sesi yang sudah ada. */
export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<User | null>(null)
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    api
      .get<{ data: User }>('/me')
      .then((res) => setUser(res.data.data))
      .catch(() => setUser(null))
      .finally(() => setLoading(false))
  }, [])

  const logout = useCallback(async () => {
    try {
      // Logout panel /admin = keluar dari Sistem Jemaat sekaligus Keuangan.
      await api.post('/admin/logout', {}, { baseURL: '/' })
    } finally {
      setUser(null)
      goToLogin()
    }
  }, [])

  const value = useMemo<AuthContextValue>(() => {
    const hasRole = (...roles: Role[]) => !!user && roles.includes(user.role)
    const can = (module: Module, level: Exclude<PermissionLevel, 'none'> = 'view') =>
      !!user && (user.role === 'admin' || RANK[user.permissions?.[module] ?? 'none'] >= RANK[level])
    return { user, loading, logout, hasRole, can }
  }, [user, loading, logout])

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

export function useAuth() {
  const ctx = useContext(AuthContext)
  if (!ctx) throw new Error('useAuth harus dipakai di dalam AuthProvider')
  return ctx
}
