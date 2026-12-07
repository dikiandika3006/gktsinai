<?php

namespace App\Keuangan\Insights\Contracts;

use App\Keuangan\Insights\InsightContext;
use App\Keuangan\Insights\InsightResult;

/**
 * Satu aturan analisis keuangan. Untuk menambah "kecerdasan" baru:
 * buat class yang mengimplementasikan interface ini, lalu daftarkan di config/insights.php.
 */
interface Insight
{
    /** @return iterable<InsightResult> kosong jika tidak ada yang perlu disampaikan */
    public function evaluate(InsightContext $context): iterable;
}
