<?php

namespace App\Keuangan\Assistant\Contracts;

use App\Keuangan\Assistant\AssistantAnswer;

/**
 * Mesin penjawab asisten. Driver bawaan: berbasis aturan (App\Keuangan\Assistant\RuleBasedAnswerer).
 * Untuk beralih ke LLM (mis. Ollama di VPS) cukup buat implementasi baru & ganti di config/assistant.php.
 */
interface Answerer
{
    public function answer(string $question): AssistantAnswer;
}
