<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StatusOutlet extends Model
{
    protected $table = 'status_outlets';

    protected $fillable = [
        'nama_status_outlet',
    ];
}
