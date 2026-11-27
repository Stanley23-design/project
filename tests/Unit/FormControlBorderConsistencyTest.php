<?php

use Tests\TestCase;

uses(TestCase::class);

it('uses the same bold border for form fields and searchable selects in cards', function () {
    $css = file_get_contents(base_path('resources/css/app.css'));

    expect($css)
        ->toContain('.card .form-control,')
        ->toContain('.card .form-select {')
        ->toContain('border: 2px solid #6c757d;')
        ->toContain('.card .select2-container .select2-selection--single')
        ->toContain('.card .form-control:focus')
        ->toContain('.card .form-select:focus')
        ->toContain('border-color: #0d6efd;');
});
