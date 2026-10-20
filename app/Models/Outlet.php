<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Outlet extends Model
{
    protected $table = 'outlets';

    protected $fillable = [
        'nama_outlet',
        'id_status_outlet',
        'id_wilayah',
        'no_telp',
    ];

    public function statusOutlet()
    {
        return $this->belongsTo(StatusOutlet::class, 'id_status_outlet');
    }

    public function wilayah()
    {
        return $this->belongsTo(Wilayah::class, 'id_wilayah');
    }
}
