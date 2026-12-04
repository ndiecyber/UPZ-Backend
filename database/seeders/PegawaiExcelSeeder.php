<?php

namespace Database\Seeders;

use App\Models\Pegawai;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class PegawaiExcelSeeder extends Seeder
{
    /**
     * Import data master pegawai UNSIL dari sheet GABUNGAN pada pegawai.xlsx ke tabel pegawai.
     * Seluruh baris (termasuk yang bertanda Muzakki / Non Muzakki di Excel) di-upsert sebagai data pegawai
     * untuk kebutuhan isi otomatis formulir pendaftaran Muzakki UNSIL.
     */
    public function run(): void
    {
        $filePath = $this->resolveExcelPath();

        if (!$filePath) {
            $this->command?->error('File Excel pegawai.xlsx tidak ditemukan.');
            return;
        }

        $spreadsheet = IOFactory::load($filePath);
        $sheet = $spreadsheet->getSheetByName('GABUNGAN');

        if (!$sheet) {
            $this->command?->error("Sheet 'GABUNGAN' tidak ditemukan di {$filePath}.");
            return;
        }

        $highestColIdx = Coordinate::columnIndexFromString($sheet->getHighestColumn());
        $headerMap = [];
        for ($c = 1; $c <= $highestColIdx; $c++) {
            $colLetter = Coordinate::stringFromColumnIndex($c);
            $headerText = mb_strtolower(trim((string) $sheet->getCell($colLetter . '1')->getFormattedValue()));
            if ($headerText !== '') {
                $headerMap[$headerText] = $colLetter;
            }
        }

        $col = fn (string $name, ?string $fallback = null): ?string => $headerMap[mb_strtolower($name)] ?? $fallback;

        $colNip        = $col('NIP', 'B');
        $colNama       = $col('Nama', 'C');
        $colStatusKeg  = $col('Status Kepegawaian', 'D');
        $colKategori   = $col('Kategori', 'E');
        $colFakultas   = $col('Fakultas', 'F');
        $colKodeFak    = $col('Kode Fakultas', 'G');
        $colUnit       = $col('Unit Kerja / Penempatan', 'H');
        $colJafung     = $col('Jabatan Fungsional (Dosen)', 'I');
        $colJabSek     = $col('Jabatan Sekarang (Dosen)', 'J');
        $colJabAsn     = $col('Jabatan ASN (Tendik)', 'K');
        $colPangkat    = $col('Pangkat', 'L');
        $colGolongan   = $col('Golongan / Ruang', 'M');
        $colNidn       = $col('NIDN', 'P');
        $colJk         = $col('Jenis Kelamin', 'Q');
        $colTempatLhr  = $col('Tempat Lahir', 'R');
        $colTglLhr     = $col('Tanggal Lahir', 'S');
        $colNoHp       = $col('No. HP / Telp', 'U');
        $colNpwp       = $col('NPWP', 'V');
        $colNik        = $col('No. KTP', 'W');
        $colAlamat     = $col('Alamat', 'X');
        $colRtRw       = $col('RT/RW', 'Y');
        $colKelurahan  = $col('Kelurahan', 'Z');
        $colKecamatan  = $col('Kecamatan', 'AA');
        $colKota       = $col('Kota / Kab.', 'AB');
        $colKodePos    = $col('Kode Pos', 'AC');
        $colEmail      = $col('Email');
        $colGajiPokok  = $col('Gaji Pokok', 'BC');
        $colTunjFung   = $col('Tunjangan Fungsional', 'BD');
        $colTunjProf   = $col('Tunjangan Profesi', 'BE');
        $colTunjJab    = $col('Tunjangan Jabatan Struktural', 'BF');
        $colTunjDosen  = $col('Tunjangan Dosen Tugas Tambahan', 'BG');
        $colTunjTukin  = $col('Tunjangan Kinerja (Tukin)', 'BH');
        $colTotalPeng  = $col('Total Penghasilan', 'BI');

        $highestRow = $sheet->getHighestRow();
        $imported = 0;
        $skipped = 0;

        $readText = function (?string $columnLetter, int $row) use ($sheet): string {
            if (!$columnLetter) {
                return '';
            }
            $val = $sheet->getCell($columnLetter . $row)->getValue();
            if ($val === null) {
                return '';
            }
            return trim(preg_replace('/\s+/u', ' ', (string) $val) ?? '');
        };

        $readInt = function (?string $columnLetter, int $row) use ($sheet): int {
            if (!$columnLetter) {
                return 0;
            }
            $cell = $sheet->getCell($columnLetter . $row);
            $raw = $cell->getDataType() === 'f' ? $cell->getCalculatedValue() : $cell->getValue();
            if ($raw === null || $raw === '') {
                return 0;
            }
            if (is_numeric($raw)) {
                return (int) round((float) $raw);
            }
            $digits = preg_replace('/[^\d\-]/', '', (string) $raw);
            return $digits !== '' ? (int) $digits : 0;
        };

        DB::transaction(function () use (
            $highestRow,
            $sheet,
            $readText,
            $readInt,
            $colNip,
            $colNama,
            $colStatusKeg,
            $colKategori,
            $colFakultas,
            $colKodeFak,
            $colUnit,
            $colJafung,
            $colJabSek,
            $colJabAsn,
            $colPangkat,
            $colGolongan,
            $colNidn,
            $colJk,
            $colTempatLhr,
            $colTglLhr,
            $colNoHp,
            $colNpwp,
            $colNik,
            $colAlamat,
            $colRtRw,
            $colKelurahan,
            $colKecamatan,
            $colKota,
            $colKodePos,
            $colEmail,
            $colGajiPokok,
            $colTunjFung,
            $colTunjProf,
            $colTunjJab,
            $colTunjDosen,
            $colTunjTukin,
            $colTotalPeng,
            &$imported,
            &$skipped
        ) {
            for ($row = 2; $row <= $highestRow; $row++) {
                $namaRaw = $readText($colNama, $row);
                if ($namaRaw === '') {
                    $skipped++;
                    continue;
                }

                $nama = $this->formatNama($namaRaw);
                $nip = $this->cleanNip($readText($colNip, $row));
                $nik = $this->cleanNik($readText($colNik, $row));

                $kategori = $readText($colKategori, $row) ?: null;
                $kodeFakultas = $readText($colKodeFak, $row) ?: null;
                $fakultas = $this->normalizeFakultas($readText($colFakultas, $row), $kodeFakultas);
                $unitKerja = $readText($colUnit, $row) ?: null;

                $jabatanSekarang = $readText($colJabSek, $row);
                $jabatanFungsional = $readText($colJafung, $row);
                $jabatanAsn = $readText($colJabAsn, $row);
                $jabatan = $jabatanSekarang ?: ($jabatanFungsional ?: ($jabatanAsn ?: ($kategori ?: null)));

                $pangkat = $readText($colPangkat, $row) ?: null;
                $golongan = $readText($colGolongan, $row) ?: null;
                $nidn = $readText($colNidn, $row) ?: null;
                $jenisKelamin = $this->normalizeJenisKelamin($readText($colJk, $row), $nip);
                $tempatLahir = $readText($colTempatLhr, $row) ?: null;
                $tanggalLahir = $this->parseTanggalLahir(
                    $colTglLhr ? $sheet->getCell($colTglLhr . $row) : null,
                    $nip
                );

                $noHp = $this->cleanPhone($readText($colNoHp, $row));
                $email = $readText($colEmail, $row) ?: null;
                $npwp = $readText($colNpwp, $row) ?: null;
                $alamatLengkap = $this->buildAlamat(
                    $readText($colAlamat, $row),
                    $readText($colRtRw, $row),
                    $readText($colKelurahan, $row),
                    $readText($colKecamatan, $row),
                    $readText($colKota, $row),
                    $readText($colKodePos, $row)
                );

                $gajiPokok = $readInt($colGajiPokok, $row);
                $tunjFung = $readInt($colTunjFung, $row);
                $tunjProf = $readInt($colTunjProf, $row);
                $tunjJab = $readInt($colTunjJab, $row);
                $tunjDosen = $readInt($colTunjDosen, $row);
                $tunjTukin = $readInt($colTunjTukin, $row);
                $totalPeng = $readInt($colTotalPeng, $row);
                if ($totalPeng === 0) {
                    $totalPeng = $gajiPokok + $tunjFung + $tunjProf + $tunjJab + $tunjDosen + $tunjTukin;
                }

                $payload = [
                    'nip'                            => $nip,
                    'nik'                            => $nik,
                    'nama'                           => mb_substr($nama, 0, 150),
                    'status_kepegawaian'             => $readText($colStatusKeg, $row) ?: null,
                    'kategori'                       => $kategori,
                    'fakultas'                       => $fakultas ? mb_substr($fakultas, 0, 150) : null,
                    'kode_fakultas'                  => $kodeFakultas ? mb_substr($kodeFakultas, 0, 20) : null,
                    'unit_kerja'                     => $unitKerja ? mb_substr($unitKerja, 0, 255) : null,
                    'jabatan'                        => $jabatan ? mb_substr($jabatan, 0, 200) : null,
                    'pangkat'                        => $pangkat ? mb_substr($pangkat, 0, 100) : null,
                    'golongan'                       => $golongan ? mb_substr($golongan, 0, 50) : null,
                    'nidn'                           => $nidn ? mb_substr($nidn, 0, 30) : null,
                    'jenis_kelamin'                  => $jenisKelamin,
                    'tempat_lahir'                   => $tempatLahir ? mb_substr($tempatLahir, 0, 100) : null,
                    'tanggal_lahir'                  => $tanggalLahir,
                    'no_hp'                          => $noHp,
                    'email'                          => $email ? mb_substr($email, 0, 150) : null,
                    'npwp'                           => $npwp ? mb_substr($npwp, 0, 40) : null,
                    'alamat_lengkap'                 => $alamatLengkap,
                    'gaji_pokok'                     => $gajiPokok,
                    'tunjangan_fungsional'           => $tunjFung,
                    'tunjangan_profesi'              => $tunjProf,
                    'tunjangan_jabatan_struktural'   => $tunjJab,
                    'tunjangan_dosen_tugas_tambahan' => $tunjDosen,
                    'tunjangan_kinerja'              => $tunjTukin,
                    'total_penghasilan'              => $totalPeng,
                ];

                if ($nip !== null) {
                    Pegawai::updateOrCreate(['nip' => $nip], $payload);
                } else {
                    Pegawai::updateOrCreate(['nama' => $payload['nama'], 'nip' => null], $payload);
                }

                $imported++;
            }
        });

        $this->command?->info("Import tabel pegawai selesai: {$imported} pegawai diproses (upsert), {$skipped} baris dilewati.");
    }

    private function resolveExcelPath(): ?string
    {
        $candidates = array_filter([
            env('PEGAWAI_EXCEL_PATH'),
            base_path('../upz-zakat-frontend/src/assets/data/pegawai.xlsx'),
            storage_path('app/pegawai.xlsx'),
        ]);

        foreach ($candidates as $path) {
            if (is_string($path) && is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    private function cleanNip(string $raw): ?string
    {
        $digits = preg_replace('/\D/', '', ltrim($raw, "'"));
        return $digits !== '' ? mb_substr($digits, 0, 30) : null;
    }

    private function cleanNik(string $raw): ?string
    {
        $digits = preg_replace('/\D/', '', ltrim($raw, "'"));
        return $digits !== '' ? mb_substr($digits, 0, 30) : null;
    }

    private function cleanPhone(string $raw): ?string
    {
        if ($raw === '' || $raw === '-') {
            return null;
        }

        $parts = preg_split('/[\/;,\r\n]+/', $raw) ?: [];
        foreach ($parts as $part) {
            $trimmed = trim($part);
            if ($trimmed === '') {
                continue;
            }
            $cleaned = preg_replace('/[^\d+]/', '', $trimmed) ?? '';
            if (str_starts_with($cleaned, '+62')) {
                $cleaned = '0' . substr($cleaned, 3);
            } elseif (str_starts_with($cleaned, '62') && strlen($cleaned) >= 11) {
                $cleaned = '0' . substr($cleaned, 2);
            }
            $digits = preg_replace('/\D/', '', $cleaned) ?? '';
            if (strlen($digits) >= 8) {
                return substr($digits, 0, 25);
            }
        }

        return null;
    }

    private function normalizeJenisKelamin(string $raw, ?string $nip): ?string
    {
        $lower = mb_strtolower($raw);
        if (str_contains($lower, 'laki') || $lower === 'l') {
            return 'Laki-laki';
        }
        if (str_contains($lower, 'perempuan') || str_contains($lower, 'wanita') || $lower === 'p') {
            return 'Perempuan';
        }

        // Fallback dari digit ke-15 NIP ASN Indonesia (1 = Laki-laki, 2 = Perempuan)
        if ($nip !== null && strlen($nip) === 18 && ctype_digit($nip)) {
            if ($nip[14] === '1') {
                return 'Laki-laki';
            }
            if ($nip[14] === '2') {
                return 'Perempuan';
            }
        }

        return null;
    }

    private function parseTanggalLahir(?Cell $cell, ?string $nip): ?string
    {
        if ($cell !== null) {
            $raw = $cell->getValue();
            if ($raw !== null && $raw !== '') {
                if ($cell->getDataType() === 'n' && is_numeric($raw) && (float) $raw > 1000) {
                    try {
                        return ExcelDate::excelToDateTimeObject((float) $raw)->format('Y-m-d');
                    } catch (\Throwable) {
                        // Lanjutkan ke fallback
                    }
                }

                $text = trim((string) $raw);
                if ($text !== '' && $text !== '-') {
                    $bulanId = [
                        'januari'   => 'January',
                        'februari'  => 'February',
                        'pebruari'  => 'February',
                        'maret'     => 'March',
                        'april'     => 'April',
                        'mei'       => 'May',
                        'juni'      => 'June',
                        'juli'      => 'July',
                        'agustus'   => 'August',
                        'september' => 'September',
                        'oktober'   => 'October',
                        'november'  => 'November',
                        'nopember'  => 'November',
                        'desember'  => 'December',
                    ];
                    $normalized = str_ireplace(array_keys($bulanId), array_values($bulanId), $text);
                    $ts = strtotime($normalized);
                    if ($ts !== false) {
                        $year = (int) date('Y', $ts);
                        if ($year >= 1930 && $year <= 2015) {
                            return date('Y-m-d', $ts);
                        }
                    }
                }
            }
        }

        // Fallback dari 8 digit pertama NIP ASN Indonesia (YYYYMMDD)
        if ($nip !== null && strlen($nip) === 18 && ctype_digit($nip)) {
            $y = (int) substr($nip, 0, 4);
            $m = (int) substr($nip, 4, 2);
            $d = (int) substr($nip, 6, 2);
            if ($y >= 1940 && $y <= 2010 && checkdate($m, $d, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $m, $d);
            }
        }

        return null;
    }

    private function normalizeFakultas(string $fakultasRaw, ?string $kodeFakultas): ?string
    {
        $byCode = [
            'FKIP'  => 'Fakultas Keguruan dan Ilmu Pendidikan (FKIP)',
            'FEB'   => 'Fakultas Ekonomi dan Bisnis',
            'FT'    => 'Fakultas Teknik',
            'FP'    => 'Fakultas Pertanian',
            'FAI'   => 'Fakultas Agama Islam',
            'FIK'   => 'Fakultas Ilmu Kesehatan',
            'FISIP' => 'Fakultas Ilmu Sosial dan Ilmu Politik (FISIP)',
            'PASCA' => 'Pascasarjana',
        ];

        $codeKey = strtoupper(trim((string) $kodeFakultas));
        if ($codeKey !== '' && isset($byCode[$codeKey])) {
            return $byCode[$codeKey];
        }

        $clean = trim($fakultasRaw);
        if ($clean === '') {
            return null;
        }

        $lower = mb_strtolower($clean);
        if (str_contains($lower, 'keguruan')) {
            return $byCode['FKIP'];
        }
        if (str_contains($lower, 'ekonomi')) {
            return $byCode['FEB'];
        }
        if (str_contains($lower, 'sosial dan ilmu politik')) {
            return $byCode['FISIP'];
        }
        if (str_contains($lower, 'pascasarjana')) {
            return $byCode['PASCA'];
        }

        return $clean;
    }

    private function buildAlamat(
        string $alamat,
        string $rtRw,
        string $kelurahan,
        string $kecamatan,
        string $kota,
        string $kodePos
    ): ?string {
        $parts = [];
        if ($alamat !== '' && $alamat !== '-') {
            $parts[] = $alamat;
        }
        if ($rtRw !== '' && $rtRw !== '-') {
            $parts[] = stripos($rtRw, 'rt') !== false ? $rtRw : "RT/RW {$rtRw}";
        }
        if ($kelurahan !== '' && $kelurahan !== '-') {
            $parts[] = stripos($kelurahan, 'kel') !== false ? $kelurahan : "Kel. {$kelurahan}";
        }
        if ($kecamatan !== '' && $kecamatan !== '-') {
            $parts[] = stripos($kecamatan, 'kec') !== false ? $kecamatan : "Kec. {$kecamatan}";
        }
        if ($kota !== '' && $kota !== '-') {
            $parts[] = $kota;
        }
        if ($kodePos !== '' && $kodePos !== '-') {
            $parts[] = $kodePos;
        }

        return !empty($parts) ? implode(', ', $parts) : null;
    }

    /**
     * Rapikan nama: jika seluruh huruf kapital (mis. "AAN KARLAN"), ubah ke Proper Case
     * sambil mempertahankan penulisan gelar yang sudah benar.
     */
    private function formatNama(string $nama): string
    {
        $nama = trim(preg_replace('/\s+/u', ' ', $nama) ?? '');
        if ($nama === '') {
            return '';
        }

        $parts = array_map('trim', explode(',', $nama));
        $namaUtama = array_shift($parts);

        // Hanya ubah ke Proper Case jika nama utama seluruhnya huruf besar atau seluruhnya huruf kecil
        if ($namaUtama === mb_strtoupper($namaUtama, 'UTF-8') || $namaUtama === mb_strtolower($namaUtama, 'UTF-8')) {
            $namaUtama = ucwords(mb_strtolower($namaUtama, 'UTF-8'));

            $gelarDepan = [
                'Prof.' => 'Prof.',
                'Dr.'   => 'Dr.',
                'Drs.'  => 'Drs.',
                'Dra.'  => 'Dra.',
                'Ir.'   => 'Ir.',
                'H.'    => 'H.',
                'Hj.'   => 'Hj.',
                'KH.'   => 'KH.',
            ];

            foreach ($gelarDepan as $gelar => $format) {
                $namaUtama = preg_replace('/\b' . preg_quote($gelar, '/') . '/i', $format, $namaUtama) ?? $namaUtama;
            }
        }

        $hasilGelar = array_values(array_filter($parts, fn ($p) => $p !== ''));

        return $namaUtama . (!empty($hasilGelar) ? ', ' . implode(', ', $hasilGelar) : '');
    }
}
