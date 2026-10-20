<?php

use Tests\TestCase;

uses(TestCase::class);

it('keeps the master barang table compact without horizontal scrolling', function () {
    $view = file_get_contents(base_path('resources/views/barang/index.blade.php'));
    $css = file_get_contents(base_path('resources/css/app.css'));

    expect($view)
        ->toContain('barang-master-table')
        ->toContain('master-unit')
        ->toContain('master-money')
        ->toContain('barang-actions');

    expect($css)
        ->toContain('table-layout: fixed')
        ->toContain('white-space: nowrap')
        ->toContain('flex-direction: column')
        ->not->toContain('overflow-x: auto');
});
