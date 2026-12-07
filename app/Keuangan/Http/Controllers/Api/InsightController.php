<?php

namespace App\Keuangan\Http\Controllers\Api;

use App\Keuangan\Http\Controllers\Controller;
use App\Keuangan\Insights\InsightEngine;
use App\Keuangan\Insights\InsightResult;
use Illuminate\Http\JsonResponse;

/** Insight keuangan untuk kartu di Dashboard. */
class InsightController extends Controller
{
    public function __invoke(InsightEngine $engine): JsonResponse
    {
        return response()->json([
            'generated_at' => now()->toIso8601String(),
            'data' => $engine->run()->map(fn (InsightResult $r) => $r->toArray())->values(),
        ]);
    }
}
