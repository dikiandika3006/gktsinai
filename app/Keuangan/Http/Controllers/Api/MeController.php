<?php

namespace App\Keuangan\Http\Controllers\Api;

use App\Keuangan\Http\Controllers\Controller;
use App\Keuangan\Http\Resources\UserResource;
use Illuminate\Http\Request;

/** Data pengguna yang login (peran & hak akses Keuangan) untuk SPA Keuangan. */
class MeController extends Controller
{
    public function __invoke(Request $request): UserResource
    {
        return new UserResource($request->user());
    }
}
