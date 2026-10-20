<?php

use Tests\TestCase;

uses(TestCase::class);

it('does not expose print buttons on either closing page', function () {
    $summaryView = file_get_contents(base_path('resources/views/daily-closing.blade.php'));
    $rekapView = file_get_contents(base_path('resources/views/daily-closing-rekap.blade.php'));

    expect($summaryView)
        ->not->toContain('window.print()')
        ->and($rekapView)
        ->not->toContain('window.print()');
});
