import { useEffect, useMemo, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { Check, EyeOff, Link2, Loader2, Search, Undo2, UserRound } from 'lucide-react'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { PageHeader } from '@/components/PageHeader'
import { Pagination } from '@/components/Pagination'
import { useClientPagination } from '@/hooks/use-client-pagination'
import { api, errorMessage } from '@/lib/api'
import { cn } from '@/lib/utils'

interface Jemaat {
  id: number
  code: string | null
  name: string
  status: string
  tercatat: boolean
  wilayah: string | null
  skor?: number
}
interface Item {
  kunci: string
  label: string
  varian: string[]
  jumlah: number
  perpuluhan: boolean
  saran: Jemaat[]
}
interface Kelompok {
  kunci: string
  items: Item[]
  saran: Jemaat[]
  jumlah: number
}
interface Tertaut {
  member: Jemaat
  items: { kunci: string; label: string; jumlah: number }[]
  jumlah: number
}
interface Data {
  belum: Kelompok[]
  sudah: Tertaut[]
  abaikan: { kunci: string; label: string; jumlah: number }[]
  ringkas: { belum: number; baris_tertandai: number }
}

const KEY = ['penanda-nama']

/**
 * Penandaan Nama: nama pemberi/pihak di Mutasi & Rekap Persembahan ditautkan ke jemaat.
 * Ejaan berbeda ("Lie Ik Mei" / "Lim Ik Mei") dikelompokkan dengan saran jemaat; bendahara yang memutuskan.
 * Hanya kolom penanda yang berubah: nominal, tanggal, teks nama & saldo tetap.
 */
export default function PenandaNamaPage() {
  const { data, isLoading } = useQuery({ queryKey: KEY, queryFn: async () => (await api.get<Data>('/penanda-nama')).data })
  const [cari, setCari] = useState('')
  const q = cari.trim().toLowerCase()

  const belum = useMemo(
    () => (data?.belum ?? []).filter((g) => !q || g.items.some((i) => (i.label + ' ' + i.varian.join(' ')).toLowerCase().includes(q)) || g.saran.some((s) => s.name.toLowerCase().includes(q))),
    [data, q],
  )
  const sudah = useMemo(
    () => (data?.sudah ?? []).filter((g) => !q || g.member.name.toLowerCase().includes(q) || g.items.some((i) => i.label.toLowerCase().includes(q))),
    [data, q],
  )
  const abaikan = useMemo(() => (data?.abaikan ?? []).filter((i) => !q || i.label.toLowerCase().includes(q)), [data, q])
  const pager = useClientPagination(belum, 15)

  return (
    <>
      <PageHeader
        title="Penandaan Nama"
        description="Tautkan nama pemberi/pihak di Mutasi & Rekap Persembahan ke data jemaat. Nominal, tanggal, dan saldo tidak berubah."
      />

      <div className="flex flex-wrap items-center gap-2">
        <div className="relative w-full max-w-sm">
          <Search className="absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
          <Input className="pl-8" placeholder="Cari nama..." value={cari} onChange={(e) => setCari(e.target.value)} />
        </div>
        {data && (
          <span className="text-sm text-muted-foreground">
            {data.ringkas.belum} nama belum ditandai · {data.ringkas.baris_tertandai} baris sudah tertaut ke jemaat
          </span>
        )}
      </div>

      {isLoading || !data ? (
        <Loader2 className="mx-auto mt-10 size-6 animate-spin text-muted-foreground" />
      ) : (
        <Tabs defaultValue="belum">
          <TabsList>
            <TabsTrigger value="belum">Belum ditandai ({belum.length})</TabsTrigger>
            <TabsTrigger value="sudah">Sudah ditandai ({sudah.length})</TabsTrigger>
            <TabsTrigger value="abaikan">Diabaikan ({abaikan.length})</TabsTrigger>
          </TabsList>

          <TabsContent value="belum" className="grid gap-3">
            <p className="text-sm text-muted-foreground">
              Nama yang mirip dikelompokkan. Centang yang benar, pilih jemaatnya (saran atau cari), lalu <strong>Tandai</strong>. Nama yang bukan
              orang (mis. QRIS, Ibadah Umum) bisa <strong>Abaikan</strong>.
            </p>
            {pager.rows.map((g) => (
              <KelompokCard key={g.kunci} kelompok={g} />
            ))}
            {belum.length === 0 && <p className="py-6 text-center text-sm text-muted-foreground">Semua nama sudah ditandai.</p>}
            <Pagination page={pager.page} pageSize={pager.pageSize} total={pager.total} onPageChange={pager.setPage} onPageSizeChange={pager.setPageSize} />
          </TabsContent>

          <TabsContent value="sudah" className="grid gap-2">
            {sudah.map((g) => (
              <Card key={g.member.id} className="gap-2 p-3">
                <div className="flex flex-wrap items-center gap-2">
                  <UserRound className="size-4 text-muted-foreground" />
                  <span className="font-medium">{g.member.name}</span>
                  <JemaatInfo j={g.member} />
                  <span className="ml-auto text-xs text-muted-foreground">{g.jumlah} baris</span>
                </div>
                <div className="flex flex-wrap gap-1.5">
                  {g.items.map((i) => (
                    <LepasChip key={i.kunci} kunci={i.kunci} label={`${i.label} (${i.jumlah})`} />
                  ))}
                </div>
              </Card>
            ))}
            {sudah.length === 0 && <p className="py-6 text-center text-sm text-muted-foreground">Belum ada nama yang ditandai.</p>}
          </TabsContent>

          <TabsContent value="abaikan" className="flex flex-wrap gap-1.5">
            {abaikan.map((i) => (
              <LepasChip key={i.kunci} kunci={i.kunci} label={`${i.label} (${i.jumlah})`} />
            ))}
            {abaikan.length === 0 && <p className="w-full py-6 text-center text-sm text-muted-foreground">Tidak ada nama yang diabaikan.</p>}
          </TabsContent>
        </Tabs>
      )}
    </>
  )
}

function JemaatInfo({ j }: { j: Jemaat }) {
  return (
    <span className="text-xs text-muted-foreground">
      {[j.code, j.wilayah, j.status].filter(Boolean).join(' · ')}
      {!j.tercatat && <Badge variant="destructive" className="ml-1">tidak tercatat</Badge>}
    </span>
  )
}

function useSimpan() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (body: { kunci: string[]; member_id?: number; abaikan?: boolean }) => (await api.post<{ message: string }>('/penanda-nama', body)).data,
    onSuccess: (res) => {
      toast.success(res.message)
      queryClient.invalidateQueries({ queryKey: KEY })
    },
    onError: (err) => toast.error(errorMessage(err)),
  })
}

function LepasChip({ kunci, label }: { kunci: string; label: string }) {
  const queryClient = useQueryClient()
  const lepas = useMutation({
    mutationFn: async () => (await api.delete<{ message: string }>('/penanda-nama', { data: { kunci: [kunci] } })).data,
    onSuccess: (res) => {
      toast.success(res.message)
      queryClient.invalidateQueries({ queryKey: KEY })
    },
    onError: (err) => toast.error(errorMessage(err)),
  })
  return (
    <span className="inline-flex items-center gap-1 rounded-md border px-2 py-0.5 text-sm">
      {label}
      <button
        type="button"
        title="Lepas penanda"
        className="rounded p-0.5 text-muted-foreground hover:bg-muted hover:text-foreground disabled:opacity-50"
        disabled={lepas.isPending}
        onClick={() => lepas.mutate()}
      >
        <Undo2 className="size-3.5" />
      </button>
    </span>
  )
}

function KelompokCard({ kelompok }: { kelompok: Kelompok }) {
  const [dipilih, setDipilih] = useState<Set<string>>(() => new Set(kelompok.items.map((i) => i.kunci)))
  const [jemaat, setJemaat] = useState<Jemaat | null>(kelompok.saran[0]?.skor && kelompok.saran[0].skor >= 0.85 ? kelompok.saran[0] : null)
  const simpan = useSimpan()

  const kunci = kelompok.items.filter((i) => dipilih.has(i.kunci)).map((i) => i.kunci)
  const bisaAbaikan = kunci.length > 0 && kunci.every((k) => k.startsWith('n:'))
  const toggle = (k: string) =>
    setDipilih((s) => {
      const n = new Set(s)
      if (n.has(k)) n.delete(k)
      else n.add(k)
      return n
    })

  return (
    <Card className="gap-3 p-3">
      <div className="grid gap-1">
        {kelompok.items.map((i) => (
          <label key={i.kunci} className="flex cursor-pointer items-start gap-2 text-sm">
            <input type="checkbox" className="mt-1" checked={dipilih.has(i.kunci)} onChange={() => toggle(i.kunci)} />
            <span className="flex-1">
              <span className="font-medium">{i.label}</span>
              {i.perpuluhan && (
                <Badge variant="secondary" className="ml-1.5">
                  No. perpuluhan · {i.varian[0]}
                </Badge>
              )}
              {!i.perpuluhan && i.varian.length > 1 && <span className="ml-1.5 text-xs text-muted-foreground">juga ditulis: {i.varian.slice(1).join(', ')}</span>}
            </span>
            <span className="text-xs whitespace-nowrap text-muted-foreground">{i.jumlah} baris</span>
          </label>
        ))}
      </div>

      <div className="grid gap-2 border-t pt-2">
        {kelompok.saran.length > 0 && (
          <div className="flex flex-wrap items-center gap-1.5 text-sm">
            <span className="text-xs text-muted-foreground">Saran:</span>
            {kelompok.saran.map((s) => (
              <button
                key={s.id}
                type="button"
                onClick={() => setJemaat(s)}
                className={cn('rounded-md border px-2 py-0.5 text-left hover:bg-muted', jemaat?.id === s.id && 'border-primary bg-primary/10')}
              >
                {s.name} <span className="text-xs text-muted-foreground">{Math.round((s.skor ?? 0) * 100)}%</span>
              </button>
            ))}
          </div>
        )}
        <div className="flex flex-wrap items-center gap-2">
          <PilihJemaat value={jemaat} onChange={setJemaat} />
          <Button size="sm" disabled={!jemaat || kunci.length === 0 || simpan.isPending} onClick={() => jemaat && simpan.mutate({ kunci, member_id: jemaat.id })}>
            {simpan.isPending ? <Loader2 className="animate-spin" /> : <Link2 />}
            Tandai{jemaat ? ` ke ${jemaat.name}` : ''}
          </Button>
          <Button size="sm" variant="outline" disabled={!bisaAbaikan || simpan.isPending} onClick={() => simpan.mutate({ kunci, abaikan: true })} title="Bukan nama orang (mis. QRIS, Ibadah Umum)">
            <EyeOff />
            Abaikan
          </Button>
        </div>
      </div>
    </Card>
  )
}

/** Cari jemaat (toleran ejaan) untuk ditautkan. */
function PilihJemaat({ value, onChange }: { value: Jemaat | null; onChange: (j: Jemaat | null) => void }) {
  const [teks, setTeks] = useState('')
  const [q, setQ] = useState('')
  const [buka, setBuka] = useState(false)
  useEffect(() => {
    const t = setTimeout(() => setQ(teks.trim()), 300)
    return () => clearTimeout(t)
  }, [teks])
  const hasil = useQuery({
    queryKey: ['penanda-nama-jemaat', q],
    queryFn: async () => (await api.get<{ data: Jemaat[] }>('/penanda-nama/jemaat', { params: { q } })).data.data,
    enabled: q.length >= 2,
  })

  if (value && !buka) {
    return (
      <button type="button" onClick={() => setBuka(true)} className="inline-flex h-8 items-center gap-1.5 rounded-lg border px-2.5 text-sm hover:bg-muted">
        <Check className="size-4 text-primary" />
        {value.name}
        <span className="text-xs text-muted-foreground">{value.code}</span>
      </button>
    )
  }

  return (
    <div className="relative w-full max-w-xs">
      <Input autoFocus={buka} placeholder="Cari jemaat lain..." value={teks} onChange={(e) => setTeks(e.target.value)} onBlur={() => setTimeout(() => setBuka(false), 150)} onFocus={() => setBuka(true)} />
      {buka && q.length >= 2 && (
        <div className="absolute z-20 mt-1 max-h-64 w-full overflow-auto rounded-lg border bg-popover p-1 shadow-md">
          {hasil.isLoading && <Loader2 className="mx-auto my-2 size-4 animate-spin text-muted-foreground" />}
          {hasil.data?.length === 0 && <p className="p-2 text-sm text-muted-foreground">Tidak ditemukan</p>}
          {hasil.data?.map((j) => (
            <button
              key={j.id}
              type="button"
              className="block w-full rounded-md px-2 py-1 text-left text-sm hover:bg-muted"
              onMouseDown={(e) => e.preventDefault()}
              onClick={() => {
                onChange(j)
                setTeks('')
                setBuka(false)
              }}
            >
              <span className="font-medium">{j.name}</span> <JemaatInfo j={j} />
            </button>
          ))}
        </div>
      )}
    </div>
  )
}
