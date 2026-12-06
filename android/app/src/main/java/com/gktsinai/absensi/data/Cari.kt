package com.gktsinai.absensi.data

import java.text.Normalizer

/**
 * Pencarian nama yang toleran ejaan:
 * - fonetik: Johanes = Yohanes = Johannes, Tjahjadi = Cahyadi, Djoko = Joko, Soetomo = Sutomo, Christina = Kristina;
 * - inisial: "ys" menemukan Yohanes Setiawan.
 */
object Cari {
    private val aksen = Regex("\\p{Mn}+")
    private val bukanHuruf = Regex("[^a-z0-9]+")
    private val ganda = Regex("(.)\\1+")

    // Urutan penting: ejaan lama dulu, lalu penyederhanaan bunyi.
    private val ganti = listOf(
        "tj" to "c", "dj" to "j", "sj" to "sy", "oe" to "u",
        "ph" to "f", "ch" to "k", "kh" to "k", "th" to "t", "gh" to "g", "ck" to "k",
        "q" to "k", "x" to "ks", "z" to "s", "v" to "f", "c" to "k", "j" to "y", "y" to "i", "h" to "",
    )

    fun dasar(s: String): String =
        Normalizer.normalize(s.lowercase(), Normalizer.Form.NFD).replace(aksen, "")

    /** Kunci fonetik satu kata/teks (spasi dipertahankan sebagai pemisah kata). */
    fun fonetik(s: String): String =
        dasar(s).split(bukanHuruf).filter { it.isNotEmpty() }.joinToString(" ") { kata ->
            var t = kata
            ganti.forEach { (a, b) -> t = t.replace(a, b) }
            t.replace(ganda, "$1")
        }

    fun inisial(nama: String): String =
        dasar(nama).split(bukanHuruf).filter { it.isNotEmpty() }.joinToString("") { it.take(1) }

    data class Kata(val asli: String, val bunyi: String)

    fun kata(query: String): List<Kata> =
        dasar(query).trim().split(Regex("\\s+")).filter { it.isNotEmpty() }.map { Kata(it, fonetik(it)) }

    private val kataRegex = Regex("[\\p{L}\\p{N}]+")

    /** Bagian [teks] yang cocok dengan pencarian, untuk disorot: potongan persis, kata yang sebunyi, atau huruf inisial. */
    fun rentang(teks: String, kata: List<Kata>): List<IntRange> {
        if (kata.isEmpty() || teks.isEmpty()) return emptyList()
        val low = dasar(teks).takeIf { it.length == teks.length } ?: teks.lowercase()
        val words = kataRegex.findAll(low).toList()
        val hasil = mutableListOf<IntRange>()
        kata.forEach { k ->
            var ada = false
            var i = low.indexOf(k.asli)
            while (i >= 0) {
                hasil += i until i + k.asli.length
                ada = true
                i = low.indexOf(k.asli, i + 1)
            }
            if (!ada && k.asli.length >= 3 && k.bunyi.isNotEmpty()) {
                words.filter { fonetik(it.value).contains(k.bunyi) }.forEach { hasil += it.range; ada = true }
            }
            if (!ada && kata.size == 1 && k.asli.length in 2..5 && k.asli.all { it.isLetter() } &&
                words.joinToString("") { it.value.take(1) }.startsWith(k.asli)
            ) {
                words.take(k.asli.length).forEach { hasil += it.range.first..it.range.first }
            }
        }
        return hasil
    }

    /**
     * Peringkat kecocokan (kecil = lebih cocok), null bila tidak cocok.
     * 0 nama diawali kata pertama · 1 cocok persis · 2 cocok bunyi · 3 cocok inisial.
     */
    fun peringkat(m: Member, kata: List<Kata>): Int? {
        if (kata.isEmpty()) return 0
        if (kata.all { m.key.contains(it.asli) }) return if (m.key.startsWith(kata.first().asli)) 0 else 1
        if (kata.all { m.key.contains(it.asli) || (it.asli.length >= 3 && it.bunyi.isNotEmpty() && m.bunyi.contains(it.bunyi)) }) return 2
        val k = kata.singleOrNull()?.asli
        if (k != null && k.length in 2..5 && k.all { it.isLetter() } && m.inisial.startsWith(k)) return 3
        return null
    }
}
