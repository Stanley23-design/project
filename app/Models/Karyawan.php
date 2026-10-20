<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Karyawan extends Model
{
    protected $table = 'karyawans';

    protected $fillable = [
        'nama_karyawan',
        'id_status_karyawan',
        'no_telp',
        'tanggal_bergabung',
    ];

    protected $casts = [
        'tanggal_bergabung' => 'date',
    ];

    public function statusKaryawan()
    {
        return $this->belongsTo(StatusKaryawan::class, 'id_status_karyawan');
    }
}
