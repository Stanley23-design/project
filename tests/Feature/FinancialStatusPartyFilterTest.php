<?php

use App\Models\Distributor;
use App\Models\FinancialBalance;
use App\Models\Outlet;
use App\Models\StatusOutlet;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('filters credit receivables and payables by selected outlet or distributor and keeps the selected label', function () {
    $region = Wilayah::create(['nama_wilayah' => 'Filter Region']);
    $status = StatusOutlet::create(['nama_status_outlet' => 'Filter Status']);
    $outlet = Outlet::create(['nama_outlet' => 'Target Outlet Filter', 'no_telp' => '08000', 'id_status_outlet' => $status->id, 'id_wilayah' => $region->id]);
    $otherOutlet = Outlet::create(['nama_outlet' => 'Other Outlet Filter', 'no_telp' => '08001', 'id_status_outlet' => $status->id, 'id_wilayah' => $region->id]);
    $supplier = Distributor::create(['nama_distributor' => 'Target Distributor Filter', 'no_telp' => '08002']);
    $otherSupplier = Distributor::create(['nama_distributor' => 'Other Distributor Filter', 'no_telp' => '08003']);
    foreach ([['piutang', $outlet->id, 'OUTLET-TARGET', 10000], ['piutang', $otherOutlet->id, 'OUTLET-OTHER', 20000], ['utang', $supplier->id, 'SUPPLIER-TARGET', 30000], ['utang', $otherSupplier->id, 'SUPPLIER-OTHER', 40000]] as $i => [$type, $party, $code, $amount]) {
        FinancialBalance::create([
            'account_type' => $type, 'source_type' => $type === 'piutang' ? FinancialBalance::SOURCE_OFFICE_SALE : FinancialBalance::SOURCE_PURCHASE,
            'source_id' => 90000 + $i, 'source_code' => $code, 'party_name' => $code,
            $type === 'piutang' ? 'outlet_id' : 'distributor_id' => $party,
            'transaction_date' => '2026-10-01 10:00:00', 'payment_type' => 'Kredit', 'original_amount' => $amount,
            'paid_amount' => 0, 'deduction_amount' => 0, 'remaining_amount' => $amount, 'status' => 'belum_lunas',
        ]);
    }
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $this->get(route('pelunasan.piutang', ['party_id' => $outlet->id]))->assertOk()->assertSee('OUTLET-TARGET')->assertDontSee('OUTLET-OTHER')->assertSee('Target Outlet Filter')->assertSee('Rp 10.000,-');
    $this->get(route('pelunasan.utang', ['party_id' => $supplier->id]))->assertOk()->assertSee('SUPPLIER-TARGET')->assertDontSee('SUPPLIER-OTHER')->assertSee('Target Distributor Filter')->assertSee('Rp 30.000,-');
    $this->getJson(route('pelunasan.status_party_options', ['jenis' => 'piutang', 'q' => 'Target Outlet']))->assertOk()->assertJsonPath('results.0.id', (string) $outlet->id);
    $this->getJson(route('pelunasan.status_party_options', ['jenis' => 'utang', 'q' => 'Target Distributor']))->assertOk()->assertJsonPath('results.0.id', (string) $supplier->id);
    $outlet->is_active = false; $outlet->save();
    $this->getJson(route('pelunasan.status_party_options', ['jenis' => 'piutang', 'q' => 'Target Outlet']))->assertOk()->assertJsonPath('results.0.id', (string) $outlet->id);
    $this->get(route('pelunasan.piutang', ['party_id' => $outlet->id]))->assertOk()->assertSee('OUTLET-TARGET');
    $this->get(route('pelunasan.status_hold_piutang'))->assertOk()->assertDontSee('id="statusPartyFilter"', false);
});

it('restricts the party lookup to users with access to the matching status page', function () {
    User::factory()->create(['is_admin' => true]);
    $user = User::factory()->create(['is_admin' => false, 'page_access' => ['pelunasan_piutang']]);
    $this->actingAs($user)->getJson(route('pelunasan.status_party_options', ['jenis' => 'piutang']))->assertOk();
    $this->getJson(route('pelunasan.status_party_options', ['jenis' => 'utang']))->assertForbidden();
    $this->getJson(route('pelunasan.status_party_options', ['jenis' => 'invalid']))->assertStatus(422);
});
