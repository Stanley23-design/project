<?php

use Tests\TestCase;

uses(TestCase::class);

it('shows the outlet input date as a YYYY-MM-DD column in the master table', function () {
    $view = file_get_contents(base_path('resources/views/outlet/nama.blade.php'));

    expect($view)
        ->toContain('Tanggal Masuk')
        ->toContain('$outlet->created_at?->format(\'Y-m-d\')');
});
