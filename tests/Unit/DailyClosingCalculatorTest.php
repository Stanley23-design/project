<?php

use Tests\TestCase;

uses(TestCase::class);

it('counts Giro clearings only on the selected closing date', function () {
    $source = file_get_contents(base_path('app/DailyClosingCalculator.php'));

    expect($source)
        ->toContain("where('due_date', '>=', \$closingDate)")
        ->toContain("where('due_date', '<', CarbonImmutable::parse(\$closingDate)->addDay()->toDateString())")
        ->not->toContain("whereDate('due_date', '<=', \$closingDate)");
});
