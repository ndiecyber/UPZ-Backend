<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pegawai', function (Blueprint $table) {
            $table->id();
            $table->string('nip', 30)->nullable()->unique();
            $table->string('nik', 30)->nullable()->index();
            $table->string('nama', 150)->index();
            $table->string('status_kepegawaian', 50)->nullable();
            $table->string('kategori', 50)->nullable(); // Dosen / Tendik
            $table->string('fakultas', 150)->nullable();
            $table->string('kode_fakultas', 20)->nullable();
            $table->string('unit_kerja', 255)->nullable();
            $table->string('jabatan', 200)->nullable();
            $table->string('pangkat', 100)->nullable();
            $table->string('golongan', 50)->nullable();
            $table->string('nidn', 30)->nullable();
            $table->string('jenis_kelamin', 20)->nullable();
            $table->string('tempat_lahir', 100)->nullable();
            $table->date('tanggal_lahir')->nullable();
            $table->string('no_hp', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('npwp', 40)->nullable();
            $table->text('alamat_lengkap')->nullable();
            $table->bigInteger('gaji_pokok')->default(0);
            $table->bigInteger('tunjangan_fungsional')->default(0);
            $table->bigInteger('tunjangan_profesi')->default(0);
            $table->bigInteger('tunjangan_jabatan_struktural')->default(0);
            $table->bigInteger('tunjangan_dosen_tugas_tambahan')->default(0);
            $table->bigInteger('tunjangan_kinerja')->default(0);
            $table->bigInteger('total_penghasilan')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pegawai');
    }
};
