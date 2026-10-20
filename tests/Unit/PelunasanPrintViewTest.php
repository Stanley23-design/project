<?php

use Tests\TestCase;

uses(TestCase::class);

it('uses the compact distributor debt layout only for multi-nota utang prints', function () {
    $source = file_get_contents(base_path('resources/views/potong-nota/status-print.blade.php'));

    expect($source)
        ->toContain('$isPayable = $type === \'utang\';')
        ->toContain('Kode Pembelian')
        ->toContain('Distributor')
        ->toContain('Total Utang')
        ->toContain('<th>Status</th>')
        ->toContain('record->status')
        ->toContain('@if($isPayable)')
        ->toContain('@else');
});
