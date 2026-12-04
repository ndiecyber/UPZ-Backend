<?php

namespace App\Models;

use App\Traits\ClearsDashboardCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ProgramPenyaluran extends Model
{
    use ClearsDashboardCache;

    protected $table = 'program_penyaluran';

    protected $fillable = [
        'kode',
        'nama',
        'slug',
        'deskripsi',
        'target_nominal',
        'status',
        'tahun',
    ];

    /**
     * Accessor slug: generate dari nama program jika kolom belum ada/null
     */
    public function getSlugAttribute(): string
    {
        return $this->attributes['slug'] ?? (Str::slug($this->nama) ?: (string) $this->id);
    }

    protected $casts = [
        'target_nominal' => 'integer',
        'tahun'          => 'integer',
    ];

    /**
     * Relasi: semua transaksi penyaluran yang terhubung ke program ini.
     */
    public function transaksi()
    {
        return $this->hasMany(Transaksi::class, 'program_id');
    }

    /**
     * Hitung jumlah penerima unik (distinct mustahik_id) dari transaksi keluar terverifikasi.
     */
    public function getJumlahPenerimaAttribute(): int
    {
        if ($this->relationLoaded('transaksi')) {
            return $this->transaksi
                ->where('jenis', 'keluar')
                ->where('status', 'terverifikasi')
                ->whereNotNull('mustahik_id')
                ->pluck('mustahik_id')
                ->unique()
                ->count();
        }
        return $this->transaksi()
            ->where('jenis', 'keluar')
            ->where('status', 'terverifikasi')
            ->whereNotNull('mustahik_id')
            ->distinct('mustahik_id')
            ->count('mustahik_id');
    }

    /**
     * Hitung jumlah donatur unik (distinct muzakki_id) dari transaksi masuk terverifikasi.
     */
    public function getJumlahDonaturAttribute(): int
    {
        if ($this->relationLoaded('transaksi')) {
            return $this->transaksi
                ->where('jenis', 'masuk')
                ->where('status', 'terverifikasi')
                ->whereNotNull('muzakki_id')
                ->pluck('muzakki_id')
                ->unique()
                ->count();
        }
        return $this->transaksi()
            ->where('jenis', 'masuk')
            ->where('status', 'terverifikasi')
            ->whereNotNull('muzakki_id')
            ->distinct('muzakki_id')
            ->count('muzakki_id');
    }

    /**
     * Hitung persentase progres donasi terkumpul (0-100)
     */
    public function getProgressAttribute(): int
    {
        if ($this->target_nominal <= 0) return 0;
        $terkumpul = $this->nominal_terkumpul;
        return (int) min(100, round(($terkumpul / $this->target_nominal) * 100));
    }

    /**
     * Total donasi yang terkumpul untuk program ini (transaksi masuk terverifikasi).
     */
    public function getNominalTerkumpulAttribute(): int
    {
        if ($this->relationLoaded('transaksi')) {
            return (int) $this->transaksi
                ->where('jenis', 'masuk')
                ->where('status', 'terverifikasi')
                ->sum('nominal');
        }
        return (int) $this->transaksi()
            ->where('jenis', 'masuk')
            ->where('status', 'terverifikasi')
            ->sum('nominal');
    }

    /**
     * Total nominal yang sudah disalurkan ke mustahik (transaksi keluar terverifikasi).
     */
    public function getNominalDisalurkanAttribute(): int
    {
        if ($this->relationLoaded('transaksi')) {
            return (int) $this->transaksi
                ->where('jenis', 'keluar')
                ->where('status', 'terverifikasi')
                ->sum('nominal');
        }
        return (int) $this->transaksi()
            ->where('jenis', 'keluar')
            ->where('status', 'terverifikasi')
            ->sum('nominal');
    }
}

