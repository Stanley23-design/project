<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GiroHoldPayment extends Model
{
    protected $fillable = [
        'giro_hold_id',
        'submission_token',
        'user_id',
        'nama_user',
        'tanggal_pelunasan',
        'amount',
        'keterangan',
    ];

    protected $casts = [
        'tanggal_pelunasan' => 'datetime',
        'amount' => 'integer',
    ];

    public function giroHold()
    {
        return $this->belongsTo(GiroHold::class);
    }
}
