<?php

use Tests\TestCase;

uses(TestCase::class);

it('uses the Per Halaman label on biaya filters', function () {
    $views = [
        resource_path('views/biaya-pengeluaran/index.blade.php'),
        resource_path('views/biaya-operasional/index.blade.php'),
    ];

    foreach ($views as $path) {
        $view = file_get_contents($path);

        expect($view)
            ->toContain('<label class="form-label text-nowrap">Per Halaman</label>');
    }
});
