<?php

namespace App\Exports;

use App\Models\Member;
use App\Support\Opsi;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ekspor data jemaat per keluarga (format "FINAL DATA JEMAAT"):
 * sheet Data Keluarga A-Z, Kepala Keluarga, Catatan (ringkasan + checklist visitasi), dan Data Lengkap.
 * Kolom HP & alamat hanya untuk Super Admin, Sekretariat, Pendeta.
 */
class MembersExport
{
    private const S_DATA = 'Data Keluarga A-Z';

    private const S_KEPALA = 'Kepala Keluarga';

    private const HEADER = ['No', 'Nama Lengkap', 'Hubungan dalam Keluarga', 'Alias', 'JK', 'Usia', 'Tgl Lahir', 'Tgl Pernikahan', 'No HP / WA', 'Check List Sudah Divisitasi', 'Terakhir Diperbarui'];

    private const LEBAR = ['A' => 5, 'B' => 36, 'C' => 17, 'D' => 14, 'E' => 5, 'F' => 6, 'G' => 12, 'H' => 12, 'I' => 17, 'J' => 15, 'K' => 17];

    private const NAVY = '1F3A5F';

    private const URUT_HUBUNGAN = ['kepala' => 0, 'suami' => 1, 'istri' => 1, 'anak' => 2, 'orang_tua' => 3, 'lainnya' => 4];

    private const CEK = '"✔ Sudah,✘ Belum"';

    public function __construct(private Collection $members, private bool $withContacts) {}

    public function download(string $nama): StreamedResponse
    {
        $book = $this->spreadsheet();

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), $nama,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function spreadsheet(): Spreadsheet
    {
        $book = new Spreadsheet;
        $book->getDefaultStyle()->getFont()->setName('Calibri')->setSize(10);

        [$keluarga, $tanpaKk] = $this->kelompok();

        $data = $book->getActiveSheet()->setTitle(self::S_DATA);
        $barisKepala = $this->sheetData($data, $keluarga, $tanpaKk);
        $this->sheetKepala($book->createSheet()->setTitle(self::S_KEPALA), $keluarga, $barisKepala);
        $this->sheetCatatan($book->createSheet()->setTitle('Catatan'), $keluarga, $tanpaKk, $data->getHighestRow());
        $this->sheetLengkap($book->createSheet()->setTitle('Data Lengkap'));
        $book->setActiveSheetIndex(0);

        return $book;
    }

    /** @return array{0: Collection<int, array{kepala: Member, anggota: Collection}>, 1: Collection<int, Member>} */
    private function kelompok(): array
    {
        $tanpaKk = $this->members->whereNull('family_id')->sortBy(fn (Member $m) => self::kunciNama($m->name))->values();

        $keluarga = $this->members->whereNotNull('family_id')->groupBy('family_id')->map(function (Collection $g) {
            $headId = $g->first()->family?->head_member_id;
            $urut = $g->sortBy(fn (Member $m) => [
                $m->id === $headId ? 0 : 1,
                self::URUT_HUBUNGAN[$m->family_relation] ?? 2, // kosong: dianggap anak
                $m->birth_date?->format('Ymd') ?? '99999999',
            ])->values();

            return ['kepala' => $urut->first(), 'anggota' => $urut];
        })->sortBy(fn ($k) => self::kunciNama($k['kepala']->name))->values();

        return [$keluarga, $tanpaKk];
    }

    /** Urut A-Z tanpa gelar (Pdt., dr., Ev., dll.). */
    private static function kunciNama(?string $nama): string
    {
        return mb_strtolower(trim(preg_replace('/^((pdt|pnt|dr|drg|ev|ir|bpk|ibu|sdr|sdri|dra?|prof|h)\.?\s+)+/i', '', (string) $nama)));
    }

    private function judul(Worksheet $s, string $judul, string $ket): void
    {
        $s->setCellValue('A1', $judul)->mergeCells('A1:K1');
        $s->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB(self::NAVY);
        $s->setCellValue('A2', $ket)->mergeCells('A2:K2');
        $s->getStyle('A2')->getFont()->setItalic(true)->getColor()->setRGB('555555');
        $s->getStyle('A2')->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        $s->getRowDimension(2)->setRowHeight(40);

        $s->fromArray(self::HEADER, null, 'A4');
        $s->getStyle('A4:K4')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::NAVY]],
            'alignment' => ['wrapText' => true, 'vertical' => Alignment::VERTICAL_CENTER, 'horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        $s->getRowDimension(4)->setRowHeight(30);
        foreach (self::LEBAR as $kol => $w) {
            $s->getColumnDimension($kol)->setWidth($w);
        }
        $s->freezePane('C5');

        $p = $s->getPageSetup();
        $p->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)->setFitToHeight(0)->setRowsToRepeatAtTopByStartAndEnd(4, 4);
        $s->getPageMargins()->setLeft(0.4)->setRight(0.4)->setTop(0.5)->setBottom(0.5);
    }

    private function tulisOrang(Worksheet $s, int $r, Member $m, ?int $no, ?Member $kepala = null): void
    {
        $hp = $m->phone ?: ($kepala && $kepala->id === $m->id ? $m->family?->phone : null);
        $s->setCellValue("A$r", $no);
        $s->setCellValue("B$r", $m->name);
        $s->setCellValue("C$r", $kepala && $kepala->id === $m->id ? 'Kepala Keluarga'
            : ($m->family_id && $m->family_relation ? Opsi::label(Opsi::HUBUNGAN, $m->family_relation) : null));
        $s->setCellValue("D$r", $m->alias);
        $s->setCellValue("E$r", $m->gender);
        $s->setCellValue("F$r", $m->age);
        if ($m->birth_date) {
            $s->setCellValue("G$r", ExcelDate::PHPToExcel($m->birth_date));
        }
        if ($m->marriage_date) {
            $s->setCellValue("H$r", ExcelDate::PHPToExcel($m->marriage_date));
        }
        if ($this->withContacts && $hp) {
            $s->setCellValueExplicit("I$r", $hp, DataType::TYPE_STRING);
        }
        if ($m->updated_at) {
            $s->setCellValue("K$r", ExcelDate::PHPToExcel($m->updated_at->copy()->timezone(config('app.timezone'))));
        }
    }

    /** Gaya untuk satu blok baris sekaligus (jauh lebih cepat daripada per sel). */
    private function gayaBlok(Worksheet $s, int $awal, int $akhir): void
    {
        if ($akhir < $awal) {
            return;
        }
        $s->getStyle("A$awal:K$akhir")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('BFBFBF');
        $s->getStyle("G$awal:H$akhir")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        $s->getStyle("K$awal:K$akhir")->getNumberFormat()->setFormatCode('dd/mm/yyyy hh:mm');
        $s->getStyle("K$awal:K$akhir")->getFont()->getColor()->setRGB('555555');
        $s->getStyle("A$awal:A$akhir")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $s->getStyle("E$awal:F$akhir")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $s->getStyle("J$awal:J$akhir")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    }

    /** Kolom J: abu-abu, kuning + pilihan ✔/✘ pada baris yang diisi (kepala keluarga / tanpa KK). */
    private function kolomCek(Worksheet $s, int $awal, int $akhir, array $barisIsi): void
    {
        if ($akhir < $awal) {
            return;
        }
        $s->getStyle("J$awal:J$akhir")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F2F2F2']],
        ]);
        foreach ($barisIsi as $r) {
            $s->getStyle("J$r")->getFill()->getStartColor()->setRGB('FFF8DC');
        }
        $v = new DataValidation;
        $v->setType(DataValidation::TYPE_LIST)->setFormula1(self::CEK)->setShowDropDown(true)
            ->setAllowBlank(true)->setShowErrorMessage(true)->setErrorTitle('Pilihan')->setError('Pilih ✔ Sudah atau ✘ Belum');
        $s->setDataValidation("J$awal:J$akhir", $v);
    }

    /** @return array<int, int> baris kepala keluarga per indeks keluarga */
    private function sheetData(Worksheet $s, Collection $keluarga, Collection $tanpaKk): array
    {
        $this->judul($s, 'Data Jemaat '.config('sij.church_name').' per Keluarga (Urut A-Z Kepala Keluarga)',
            'Sumber: Sistem Informasi Jemaat, diunduh '.now()->translatedFormat('d F Y H:i').'. '
            .'Baris tebal berwarna = kepala keluarga (urut A-Z), di bawahnya anggota keluarga. JK: L = Laki-laki, P = Perempuan. '
            .'Kolom J (kuning) diisi pada baris kepala keluarga: pilih ✔ Sudah atau ✘ Belum setelah visitasi. Kolom K = kapan data orang tersebut terakhir diperbarui di sistem.');

        $r = 5;
        $barisKepala = [];
        foreach ($keluarga as $i => $k) {
            $barisKepala[$i] = $r;
            foreach ($k['anggota'] as $j => $m) {
                $this->tulisOrang($s, $r, $m, $j === 0 ? $i + 1 : null, $k['kepala']);
                $r++;
            }
        }
        $this->gayaBlok($s, 5, $r - 1);
        foreach ($barisKepala as $h) {
            $s->getStyle("A$h:K$h")->applyFromArray([
                'font' => ['bold' => true],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E3EBF5']],
            ]);
        }
        $this->kolomCek($s, 5, $r - 1, $barisKepala);

        if ($tanpaKk->isNotEmpty()) {
            $s->setCellValue("A$r", 'Belum memiliki ID KK (perlu diverifikasi)')->mergeCells("A$r:K$r");
            $s->getStyle("A$r")->getFont()->setBold(true);
            $s->getStyle("A$r:K$r")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('D9D9D9');
            $r++;
            $awal = $r;
            foreach ($tanpaKk as $m) {
                $this->tulisOrang($s, $r, $m, null);
                $r++;
            }
            $this->gayaBlok($s, $awal, $r - 1);
            $this->kolomCek($s, $awal, $r - 1, range($awal, $r - 1));
        }

        return $barisKepala;
    }

    private function sheetKepala(Worksheet $s, Collection $keluarga, array $barisKepala): void
    {
        $this->judul($s, 'Daftar Kepala Keluarga '.config('sij.church_name').' (A-Z)',
            'Hanya kepala keluarga, urut abjad A-Z (gelar Pdt., dr., Ev. diabaikan dalam pengurutan). '
            .'Kolom J hanya menampilkan isian dari sheet '.self::S_DATA.'; isi di sheet tersebut.');

        $r = 5;
        foreach ($keluarga as $i => $k) {
            $this->tulisOrang($s, $r, $k['kepala'], $i + 1, $k['kepala']);
            $src = "'".self::S_DATA."'!J".$barisKepala[$i];
            $s->setCellValue("J$r", "=IF($src=\"\",\"\",$src)");
            $r++;
        }
        $this->gayaBlok($s, 5, $r - 1);
    }

    private function sheetCatatan(Worksheet $s, Collection $keluarga, Collection $tanpaKk, int $akhir): void
    {
        $d = "'".self::S_DATA."'!";
        $s->getColumnDimension('A')->setWidth(38);
        $s->getColumnDimension('B')->setWidth(92);
        $s->setCellValue('A1', 'Catatan');
        $s->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB(self::NAVY);

        $awalTanpaKk = $akhir - $tanpaKk->count() + 1;
        $baris = [
            3 => ['Ringkasan', null],
            4 => ['Jumlah kepala keluarga', "=COUNT({$d}A5:A$akhir)"],
            5 => ['Jumlah jemaat tercatat', "=COUNTA({$d}B5:B$akhir)"],
            6 => ['Belum memiliki ID KK (orang)', $tanpaKk->isEmpty() ? 0 : "=COUNTA({$d}B$awalTanpaKk:B$akhir)"],
            7 => ['Sudah divisitasi', "=COUNTIF({$d}J5:J$akhir,\"✔ Sudah\")"],
            8 => ['Belum divisitasi (ditandai Belum)', "=COUNTIF({$d}J5:J$akhir,\"✘ Belum\")"],
            9 => ['Persentase sudah divisitasi', '=IFERROR(B7/(B4+B6),0)'],
            11 => ['Cara memakai', null],
            12 => ['Mengisi checklist', 'Pada sheet '.self::S_DATA.', pilih ✔ Sudah atau ✘ Belum di kolom J (kuning) pada baris kepala keluarga. '
                .'Checklist dihitung per keluarga. Sheet '.self::S_KEPALA.' dan ringkasan di atas ikut berubah otomatis.'],
            13 => ['Pengurutan', 'A-Z berdasarkan nama kepala keluarga tanpa gelar (Pdt., dr., Ev.). Di dalam keluarga: kepala keluarga, pasangan, anak (tertua dulu), orang tua, lainnya.'],
            14 => ['Sumber data', 'Sistem Informasi Jemaat. Perbaikan data dilakukan di sistem, bukan di file ini.'],
        ];
        foreach ($baris as $r => [$a, $b]) {
            $s->setCellValue("A$r", $a);
            if ($b !== null) {
                $s->setCellValue("B$r", $b);
            }
        }
        $s->getStyle('B9')->getNumberFormat()->setFormatCode('0.0%');
        $s->getStyle('B4:B9')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        foreach ([3, 11] as $r) {
            $s->getStyle("A$r")->getFont()->setBold(true)->getColor()->setRGB(self::NAVY);
        }
        $s->getStyle('B12:B14')->getAlignment()->setWrapText(true);

        // Data yang perlu dilengkapi, per keluarga.
        $r = 16;
        $s->setCellValue("A$r", 'Perlu diverifikasi')->setCellValue("B$r", 'Alasan');
        $s->getStyle("A$r:B$r")->getFont()->setBold(true)->getColor()->setRGB(self::NAVY);
        $r++;
        $cek = function (Member $m): array {
            return array_values(array_filter([
                $m->birth_date ? null : 'usia/tgl lahir kosong',
                $m->gender ? null : 'JK kosong',
            ]));
        };
        foreach ($keluarga as $k) {
            $alasan = $k['anggota']->map(fn (Member $m) => ($c = $cek($m)) ? $m->name.': '.implode(', ', $c) : null)->filter()->values();
            if ($alasan->isNotEmpty()) {
                $s->setCellValue("A$r", $k['kepala']->name)->setCellValue("B$r", $alasan->join('; '));
                $r++;
            }
        }
        foreach ($tanpaKk as $m) {
            $s->setCellValue("A$r", $m->name)->setCellValue("B$r", implode('; ', array_merge(['Belum memiliki ID KK'], $cek($m))));
            $r++;
        }
        $s->getStyle('B17:B'.max(17, $r))->getAlignment()->setWrapText(true);
    }

    /** Semua kolom (seperti ekspor lama) untuk keperluan olah data. */
    private function sheetLengkap(Worksheet $s): void
    {
        $h = ['Kode', 'No Induk', 'Nama', 'Alias', 'Kelamin', 'Tanggal Lahir', 'Umur', 'ID KK', 'Hubungan', 'Wilayah',
            'Status Keanggotaan', 'Status Keaktifan', 'Tgl Pernikahan', 'Komisi', 'Terakhir Diperbarui'];
        if ($this->withContacts) {
            array_push($h, 'No. HP', 'Alamat');
        }
        $s->fromArray($h, null, 'A1');
        $s->getStyle('A1:'.$s->getHighestColumn().'1')->getFont()->setBold(true);

        $r = 2;
        foreach ($this->members as $m) {
            $row = [
                $m->code, $m->old_registration_no, $m->name, $m->alias, $m->gender,
                $m->birth_date?->format('d/m/Y'), $m->age, $m->family?->code,
                Opsi::label(Opsi::HUBUNGAN, $m->family_relation), $m->family?->region?->name,
                Opsi::label(Opsi::KEANGGOTAAN, $m->membership_status), Opsi::label(Opsi::KEAKTIFAN, $m->activity_status),
                $m->marriage_date?->format('d/m/Y'), $m->commissions->pluck('name')->join(', '),
                $m->updated_at?->timezone(config('app.timezone'))->format('d/m/Y H:i'),
            ];
            if ($this->withContacts) {
                array_push($row, $m->phone ?? $m->family?->phone, $m->family?->address);
            }
            foreach ($row as $i => $v) {
                $s->setCellValueExplicit([$i + 1, $r], $v, DataType::TYPE_STRING);
            }
            $r++;
        }
        foreach (range(1, count($h)) as $i) {
            $s->getColumnDimensionByColumn($i)->setAutoSize(true);
        }
        $s->freezePane('A2');
        $s->setAutoFilter('A1:'.$s->getHighestColumn().max(1, $r - 1));
    }
}
