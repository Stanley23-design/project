<?php

use App\Models\User;
use App\Services\PaymentCorrectionAudit;
use Illuminate\Support\Facades\DB;

it('records the original and corrected values with the actor', function () {
    $user = User::factory()->create(['name' => 'Correction Tester']);
    app(PaymentCorrectionAudit::class)->record('pelunasan', 5, 6, $user,
        ['method' => 'giro', 'amount' => 25000], ['method' => 'transfer', 'amount' => 30000]);
    $row = DB::table('payment_correction_audits')->first();
    expect($row->payment_type)->toBe('pelunasan')->and((int) $row->payment_id)->toBe(5)
        ->and($row->user_name)->toBe('Correction Tester')
        ->and(json_decode($row->before_values, true))->toEqual(['method' => 'giro', 'amount' => 25000])
        ->and(json_decode($row->after_values, true))->toEqual(['method' => 'transfer', 'amount' => 30000]);
});

it('rolls back the audit if the correction transaction fails', function () {
    $user = User::factory()->create();
    try {
        DB::transaction(function () use ($user) {
            app(PaymentCorrectionAudit::class)->record('giro_clearing', 7, 6, $user, ['amount' => 10], ['amount' => 20]);
            throw new RuntimeException('Simulated correction failure');
        });
    } catch (RuntimeException $e) {
        expect($e->getMessage())->toBe('Simulated correction failure');
    }
    expect(DB::table('payment_correction_audits')->count())->toBe(0);
});
