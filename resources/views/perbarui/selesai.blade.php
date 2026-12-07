@extends('layouts.mobile')
@section('title', 'Pemutakhiran Data Keluarga')
@section('heading', 'Pemutakhiran Data Keluarga')
@section('subheading', $u->family->code.' · '.($u->family->head?->name ?? config('sij.church_name')))
@section('content')
    <div class="rounded-2xl bg-white p-8 text-center shadow-sm ring-1 ring-slate-200">
        @if ($tutup)
            <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-slate-400 text-3xl text-white">i</div>
            <p class="mt-4 text-xl font-bold">Link ini sudah tidak berlaku</p>
            <p class="mt-1 text-slate-600">
                @if (in_array($u->status, ['disetujui', 'ditolak'], true))
                    Data keluarga sudah diperiksa sekretariat. Terima kasih atas bantuannya.
                @else
                    Masa berlaku link sudah habis. Silakan minta link baru ke sekretariat gereja.
                @endif
            </p>
        @else
            <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-indigo-600 text-3xl text-white">&#10003;</div>
            <p class="mt-4 text-xl font-bold">Terima kasih{{ $u->filled_by ? ', '.$u->filled_by : '' }}!</p>
            <p class="mt-1 text-slate-600">Data keluarga sudah kami terima dan akan diperiksa sekretariat gereja. Tuhan Yesus memberkati.</p>
            <a href="{{ route('perbarui.show', ['token' => $u->token, 'ubah' => 1]) }}" class="btn btn-light mt-6 w-full">Ada yang salah? Perbaiki lagi</a>
        @endif
    </div>
@endsection
