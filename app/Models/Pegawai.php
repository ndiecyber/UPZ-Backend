<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pegawai extends Model
{
    protected $table = 'pegawai';

    protected $fillable = [
        'nip',
        'nik',
        'nama',
        'status_kepegawaian',
        'kategori',
        'fakultas',
        'kode_fakultas',
        'unit_kerja',
        'jabatan',
        'pangkat',
        'golongan',
        'nidn',
        'jenis_kelamin',
        'tempat_lahir',
        'tanggal_lahir',
        'no_hp',
        'email',
        'npwp',
        'alamat_lengkap',
        'gaji_pokok',
        'tunjangan_fungsional',
        'tunjangan_profesi',
        'tunjangan_jabatan_struktural',
        'tunjangan_dosen_tugas_tambahan',
        'tunjangan_kinerja',
        'total_penghasilan',
    ];

    protected $casts = [
        'tanggal_lahir'                  => 'date:Y-m-d',
        'gaji_pokok'                     => 'integer',
        'tunjangan_fungsional'           => 'integer',
        'tunjangan_profesi'              => 'integer',
        'tunjangan_jabatan_struktural'   => 'integer',
        'tunjangan_dosen_tugas_tambahan' => 'integer',
        'tunjangan_kinerja'              => 'integer',
        'total_penghasilan'              => 'integer',
    ];
}
