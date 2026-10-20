<?php

use App\Support\NavigationAccess;
use Tests\TestCase;

uses(TestCase::class);

it('exposes dedicated Giro Hold navigation entries', function () {
    $pages = collect(NavigationAccess::pageSections())
        ->flatMap(fn (array $section) => $section)
        ->all();

    expect($pages)
        ->toHaveKey('pelunasan_hold_piutang', 'Status Hold Piutang Giro')
        ->toHaveKey('pelunasan_hold_utang', 'Status Hold Utang Giro');

    expect(NavigationAccess::routeNameForKey('pelunasan_hold_piutang'))
        ->toBe('pelunasan.status_hold_piutang')
        ->and(NavigationAccess::routeNameForKey('pelunasan_hold_utang'))
        ->toBe('pelunasan.status_hold_utang');
});
