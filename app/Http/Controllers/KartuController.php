<?php

namespace App\Http\Controllers;

use App\Models\Member;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Http\Request;

/** Kartu QR jemaat untuk dipindai aplikasi absensi Android. Isi QR = kode jemaat. */
class KartuController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();
        $ids = collect(explode(',', (string) $request->query('ids')))->map(fn ($v) => (int) $v)->filter();

        $members = Member::query()
            ->with(['family.region', 'family.head'])
            ->when($request->filled('kk'), fn ($q) => $q->where('family_id', $request->integer('kk')))
            ->when($ids->isNotEmpty(), fn ($q) => $q->whereIn('id', $ids))
            ->when(! $request->filled('kk') && $ids->isEmpty(), fn ($q) => $q->whereRaw('1 = 0'))
            ->whereNotNull('code')
            ->orderBy('family_id')->orderBy('name')
            ->limit(500)
            ->get()
            ->filter(fn (Member $m) => $user->can('view', $m));

        abort_if($members->isEmpty(), 404, 'Tidak ada jemaat untuk dicetak.');

        $qr = new QRCode(new QROptions(['outputBase64' => true, 'scale' => 6, 'addQuietzone' => false, 'eccLevel' => QRCode::ECC_M]));
        $cards = $members->map(fn (Member $m) => [
            'name' => $m->name,
            'code' => $m->code,
            'info' => collect([$m->family?->head?->name ? 'KK '.$m->family->head->name : null, $m->family?->region?->name])->filter()->implode(' · '),
            'qr' => $qr->render($m->code),
        ]);

        return view('kartu.qr', ['cards' => $cards, 'church' => config('sij.church_name')]);
    }
}
