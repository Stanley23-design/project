<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Satuan extends Model
{
    use HasFactory;

    protected $fillable = [
        'dus',
        'pack',
        'pcs',
        'custom_units',
        'nama_dus',
        'nama_pack',
        'nama_pcs',
    ];

    protected $casts = ['custom_units' => 'boolean'];

    public function unitOptions(): array
    {
        $options = [];
        foreach (['dus' => 'Dus', 'pack' => 'Pack', 'pcs' => 'Pcs'] as $key => $defaultLabel) {
            $label = $this->custom_units ? trim((string) $this->{'nama_'.$key}) : $defaultLabel;
            if ($label !== '') {
                $options[$key] = ['label' => $label, 'quantity' => $this->{$key}];
            }
        }

        return $options;
    }

    public function labelFor(string $key): string
    {
        $key = strtolower($key);
        return $this->unitOptions()[$key]['label'] ?? ucfirst($key);
    }
}
