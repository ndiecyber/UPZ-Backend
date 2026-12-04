<?php

namespace App\Models;

use App\Traits\ClearsDashboardCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Muzakki extends Model
{
    use ClearsDashboardCache;

    protected $table = 'muzakki';

    protected $fillable = [
        'nama',
        'nik',
        'nip',
        'jenis_kelamin',
        'tempat_lahir',
        'tanggal_lahir',
        'pekerjaan',
        'alamat_lengkap',
        'email',
        'no_hp',
        'kategori',
        'unit_kerja',
        'jenis_zakat',
        'frekuensi',
        'nominal',
        'metode_pembayaran',
        'kesepakatan_zakat',
        'pilihan_bank',
        'pilihan_ewallet',
        'tipe_muzakki',
    ];

    protected $casts = [
        'kesepakatan_zakat' => 'array',
        'nominal'           => 'float',
    ];

    public function transaksi()
    {
        return $this->hasMany(Transaksi::class);
    }

    /**
     * Operator LIKE yang kompatibel lintas PostgreSQL (ilike) & SQLite/MySQL (like).
     */
    public static function likeOperator(): string
    {
        return DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
    }

    /**
     * Tentukan apakah muzakki termasuk kategori Dosen & Staf UNSIL secara konsisten.
     */
    public function isUnsilKategori(): bool
    {
        if (!empty($this->kategori)) {
            if (
                stripos($this->kategori, 'Dosen') !== false ||
                stripos($this->kategori, 'Staf') !== false ||
                stripos($this->kategori, 'Civitas') !== false ||
                stripos($this->kategori, 'UNSIL') !== false
            ) {
                return true;
            }
            if (stripos($this->kategori, 'Umum') !== false) {
                return false;
            }
        }

        return (!empty($this->unit_kerja) && !in_array($this->unit_kerja, ['Masyarakat Umum', 'Umum', ''], true))
            || !empty($this->nip);
    }

    /**
     * Label kategori yang seragam ("Dosen & Staf UNSIL" atau "Muzakki Umum").
     */
    public function getKategoriLabelAttribute(): string
    {
        return $this->kategori ?: ($this->isUnsilKategori() ? 'Dosen & Staf UNSIL' : 'Muzakki Umum');
    }

    /**
     * Nomor Pokok Wajib Zakat (NPWZ) deterministik berbasis tahun daftar & ID muzakki.
     */
    public function getNpwzAttribute(): string
    {
        $year = $this->created_at ? $this->created_at->format('Y') : date('Y');
        return sprintf('MZK-%s-%06d', $year, (int) $this->id);
    }

    /**
     * Ambil nominal zakat efektif dari satu item kesepakatan_zakat
     * (mendukung format Unsil {komponen, nominal: gaji, zakat: tagihan} maupun format standar {jenis, nominal: tagihan}).
     */
    public static function extractKesepakatanNominal(array $item): float
    {
        if (isset($item['zakat'])) {
            return (float) $item['zakat'];
        }
        return (float) ($item['nominal'] ?? 0);
    }

    /**
     * Scope query untuk kategori Dosen & Staf UNSIL
     */
    public function scopeDosenStaf($query)
    {
        $op = self::likeOperator();

        return $query->where(function ($q) use ($op) {
            $q->where(function ($sub) use ($op) {
                $sub->where('kategori', $op, '%Dosen%')
                    ->orWhere('kategori', $op, '%Staf%')
                    ->orWhere('kategori', $op, '%Civitas%')
                    ->orWhere('kategori', $op, '%UNSIL%');
            })->orWhere(function ($sub) {
                $sub->whereNull('kategori')
                    ->where(function ($sub2) {
                        $sub2->whereNotNull('nip')
                             ->orWhere(function ($sub3) {
                                 $sub3->whereNotNull('unit_kerja')
                                      ->where('unit_kerja', '!=', '')
                                      ->where('unit_kerja', '!=', 'Masyarakat Umum')
                                      ->where('unit_kerja', '!=', 'Umum');
                             });
                    });
            });
        });
    }

    /**
     * Scope query untuk kategori Masyarakat Umum
     */
    public function scopeUmum($query)
    {
        $op = self::likeOperator();

        return $query->where(function ($q) use ($op) {
            $q->where('kategori', $op, '%Umum%')
              ->orWhere(function ($sub) {
                  $sub->whereNull('kategori')
                      ->whereNull('nip')
                      ->where(function ($sub2) {
                          $sub2->whereNull('unit_kerja')
                               ->orWhere('unit_kerja', '')
                               ->orWhere('unit_kerja', 'Masyarakat Umum')
                               ->orWhere('unit_kerja', 'Umum');
                      });
              });
        });
    }
}
