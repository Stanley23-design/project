<?php

use Tests\TestCase;

uses(TestCase::class);

it('uses compact sidebar sizing so content tables have more room', function () {
    $source = file_get_contents(base_path('resources/views/layouts/sidebar.blade.php'));

    expect($source)
        ->toContain('width: 15rem;')
        ->toContain('min-width: 15rem;')
        ->toContain('min-height: 2.25rem;')
        ->toContain('font-size: calc(.8rem + 1px);');
});
