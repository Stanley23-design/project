<?php

use App\Models\Barang;
use App\Models\Outlet;
use App\Models\Satuan;
use App\Models\StatusOutlet;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('searches inactive barang outlet and wilayah independently of their table page', function () {
    $unit = Satuan::create(['dus' => 1, 'pack' => 2, 'pcs' => 6]);
    $status = StatusOutlet::create(['nama_status_outlet' => 'Search Status']);
    $region = Wilayah::create(['nama_wilayah' => 'Wilayah Unik Lama']);
    $outlet = Outlet::create(['nama_outlet' => 'Outlet Unik Lama', 'no_telp' => '08000', 'id_status_outlet' => $status->id, 'id_wilayah' => $region->id]);
    $barang = Barang::create(['nama_barang' => 'Barang Unik Lama', 'id_satuan' => $unit->id, 'qtystok' => 0, 'stok_sub' => 0, 'stok_super_sub' => 0, 'harga_modal' => 100, 'harga_jual_dus' => 200, 'grand_total' => 0]);
    foreach ([$region, $outlet, $barang] as $record) { $record->is_active = false; $record->save(); }
    for ($i = 0; $i < 11; $i++) {
        $newRegion = Wilayah::create(['nama_wilayah' => 'Wilayah Lain '.$i]); $newRegion->is_active = false; $newRegion->save();
        $newOutlet = $outlet->replicate(); $newOutlet->nama_outlet = 'Outlet Lain '.$i; $newOutlet->save();
        $newBarang = $barang->replicate(); $newBarang->nama_barang = 'Barang Lain '.$i; $newBarang->save();
    }
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    foreach ([['barang', 'Barang Unik Lama'], ['outlet', 'Outlet Unik Lama'], ['wilayah', 'Wilayah Unik Lama']] as [$type, $name]) {
        $this->get("/{$type}/nonaktif")->assertOk()->assertDontSee($name);
        $this->get("/{$type}/nonaktif?q=Unik")->assertOk()->assertSee($name)->assertDontSee('Lain 10');
        $this->getJson("/{$type}/nonaktif?format=options&q=Unik")->assertOk()->assertJsonPath('results.0.text', $name);
    }
});

it('filters the inactive table by the selected record even when names match', function () {
    $first = Wilayah::create(['nama_wilayah' => 'Wilayah Nama Sama']);
    $second = Wilayah::create(['nama_wilayah' => 'Wilayah Nama Sama']);
    foreach ([$first, $second] as $region) { $region->is_active = false; $region->save(); }
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get('/wilayah/nonaktif?selected_id='.$first->id)
        ->assertOk()->assertSee(route('wilayah.aktivasi', $first->id))
        ->assertDontSee(route('wilayah.aktivasi', $second->id));
});
