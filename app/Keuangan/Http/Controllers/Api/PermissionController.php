<?php

namespace App\Keuangan\Http\Controllers\Api;

use App\Keuangan\Http\Controllers\Controller;
use App\Keuangan\Http\Requests\PermissionRequest;
use App\Keuangan\Services\PermissionService;
use Illuminate\Http\JsonResponse;

/** Menu Hak Akses (admin): matriks role × modul. */
class PermissionController extends Controller
{
    public function __construct(private PermissionService $permissions) {}

    public function index(): JsonResponse
    {
        return response()->json($this->permissions->matrixForEditing());
    }

    public function update(PermissionRequest $request): JsonResponse
    {
        $this->permissions->save($request->validated('permissions'), $request->validated('cash_accounts'));

        return response()->json([
            'message' => 'Hak akses disimpan.',
            ...$this->permissions->matrixForEditing(),
        ]);
    }
}
