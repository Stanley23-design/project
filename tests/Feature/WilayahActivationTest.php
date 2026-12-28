<?php

use App\Models\Outlet;
use App\Models\StatusOutlet;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('blocks deactivation until every linked outlet is inactive and preserves links on reactivation', function () {
    $region = Wilayah::create(['nama_wilayah' => 'Wilayah Aktivasi Test']);
    $status = StatusOutlet::create(['nama_status_outlet' => 'Status Aktivasi Test']);
    $outlet = Outlet::create(['nama_outlet' => 'Outlet Aktivasi Test', 'no_telp' => '08000', 'id_status_outlet' => $status->id, 'id_wilayah' => $region->id]);
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $this->from('/wilayah')->patch("/wilayah/{$region->id}/aktivasi", ['is_active' => 0])->assertRedirect('/wilayah')->assertSessionHasErrors('is_active');
    $this->patch("/outlet/{$outlet->id}/aktivasi", ['is_active' => 0])->assertRedirect('/outlet');
    $this->patch("/wilayah/{$region->id}/aktivasi", ['is_active' => 0])->assertRedirect('/wilayah');
    $this->get('/wilayah/nonaktif')->assertOk()->assertSee('Wilayah Aktivasi Test');
    $this->get('/wilayah')->assertOk()->assertDontSee('Wilayah Aktivasi Test');
    $this->get('/barang-keluar/create')->assertOk()->assertDontSee('Wilayah Aktivasi Test');
    $this->from('/outlet')->patch("/outlet/{$outlet->id}/aktivasi", ['is_active' => 1])->assertSessionHasErrors('is_active');
    $this->from('/outlet')->post('/outlet/store', ['nama_outlet' => 'Outlet Baru Test', 'no_telp' => '08001', 'id_status_outlet' => $status->id, 'id_wilayah' => $region->id])->assertSessionHasErrors('id_wilayah');
    $this->assertDatabaseMissing('outlets', ['nama_outlet' => 'Outlet Baru Test']);
    expect($outlet->fresh()->id_wilayah)->toBe($region->id);
    $this->patch("/wilayah/{$region->id}/aktivasi", ['is_active' => 1])->assertRedirect('/wilayah');
    $this->get('/wilayah')->assertOk()->assertSee('Wilayah Aktivasi Test');
});
