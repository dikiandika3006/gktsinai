<?php

namespace App\Keuangan\Http\Controllers\Api;

use App\Keuangan\Http\Controllers\Controller;
use App\Keuangan\Services\PenandaNamaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Menu Penandaan Nama: tautkan nama pemberi/pihak di Mutasi & Rekap Persembahan ke jemaat (admin & bendahara). */
class PenandaNamaController extends Controller
{
    public function __construct(private PenandaNamaService $penanda) {}

    public function index(): JsonResponse
    {
        return response()->json($this->penanda->daftar());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kunci' => ['required', 'array', 'min:1', 'max:500'],
            'kunci.*' => ['required', 'string', 'max:200', 'regex:/^(n:.+|t:\d+)$/'],
            'abaikan' => ['boolean'],
            'member_id' => ['nullable', 'required_unless:abaikan,true', 'integer', 'exists:members,id'],
        ]);
        $abaikan = (bool) ($data['abaikan'] ?? false);
        $berubah = $this->penanda->tandai($data['kunci'], $abaikan ? null : (int) $data['member_id'], $abaikan, $request->user()->id);

        return response()->json(['message' => $abaikan ? 'Nama diabaikan.' : "Nama ditandai; {$berubah} baris Mutasi/Rekap diperbarui.", 'berubah' => $berubah]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kunci' => ['required', 'array', 'min:1', 'max:500'],
            'kunci.*' => ['required', 'string', 'max:200', 'regex:/^(n:.+|t:\d+)$/'],
        ]);
        $berubah = $this->penanda->lepas($data['kunci']);

        return response()->json(['message' => "Penanda dilepas; {$berubah} baris diperbarui.", 'berubah' => $berubah]);
    }

    public function jemaat(Request $request): JsonResponse
    {
        $q = (string) ($request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? '');

        return response()->json(['data' => $this->penanda->cariJemaat($q)]);
    }
}
