<?php

namespace App\Keuangan\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Hanya pengguna yang punya peran Keuangan (User::financeRole) yang boleh memakai modul Keuangan. */
class EnsureAksesKeuangan
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->aksesKeuangan(), 403, 'Anda tidak memiliki akses ke modul Keuangan.');

        return $next($request);
    }
}
