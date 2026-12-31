<?php

use App\Models\User;
use App\Models\Satuan;
use App\Models\Barang;

beforeEach(function () {
    config()->set('features.custom_units', true);
});

it('shows pcs per middle unit in both product selectors without changing the calculation factors', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $unit = Satuan::create(['dus' => 1, 'pack' => 3, 'pcs' => 30, 'custom_units' => true, 'nama_dus' => 'Dus', 'nama_pack' => 'renceng', 'nama_pcs' => 'Pcs']);
    $product = Barang::create(['nama_barang' => 'Selector test', 'id_satuan' => $unit->id, 'qtystok' => 1, 'stok_sub' => 0, 'stok_super_sub' => 0, 'harga_modal' => 900, 'harga_jual_dus' => 1200, 'grand_total' => 900]);
    $html = $this->actingAs($user)->get('/barang')->assertOk()->getContent();
    $document = new DOMDocument();
    $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    foreach (['addSatuan', 'editSatuan'.$product->id] as $select) {
        $option = $xpath->query('//select[@id="'.$select.'"]/option[@value="'.$unit->id.'"]')->item(0);
        expect($option)->not->toBeNull()
            ->and(trim($option->textContent))->toBe('Dus / 1, renceng / 3, Pcs / 10')
            ->and($option->getAttribute('data-pcs-per-dus'))->toBe('30');
    }
    expect($unit->fresh()->pcs)->toBe(30);
});

it('keeps a manually opened custom unit as loose stock when editing a product', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $unit = Satuan::create(['dus' => 1, 'pack' => 10, 'pcs' => null, 'nama_dus' => 'Karung', 'nama_pack' => 'Ikat', 'custom_units' => true]);
    $product = Barang::create(['nama_barang' => 'Manual split', 'id_satuan' => $unit->id, 'qtystok' => 2, 'stok_sub' => 0, 'stok_super_sub' => 0, 'harga_modal' => 1000, 'harga_jual_dus' => 2000, 'grand_total' => 2000]);
    $this->actingAs($user)->put('/barang/'.$product->id, ['id_satuan' => $unit->id, 'nama_barang' => $product->nama_barang, 'qtystok' => 1, 'stok_sub' => 10, 'stok_super_sub' => 0, 'harga_modal' => 1000, 'harga_jual_dus' => 2000])->assertSessionHasNoErrors();
    expect($product->fresh()->qtystok)->toBe(1)->and($product->fresh()->stok_sub)->toBe(10);
});

it('does not recalculate existing selling prices when manually changing only custom stock', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $unit = Satuan::create(['dus' => 1, 'pack' => 10, 'pcs' => null, 'nama_dus' => 'Karung', 'nama_pack' => 'Ikat', 'custom_units' => true]);
    $product = Barang::create(['nama_barang' => 'Stock split price guard', 'id_satuan' => $unit->id, 'qtystok' => 2, 'stok_sub' => 0, 'stok_super_sub' => 0, 'harga_modal' => 1000, 'harga_jual_dus' => 2000, 'harga_jual_pack' => 177, 'harga_jual_pcs' => 31, 'grand_total' => 2000]);
    $this->actingAs($user)->put('/barang/'.$product->id, ['id_satuan' => $unit->id, 'nama_barang' => $product->nama_barang, 'qtystok' => 1, 'stok_sub' => 10, 'stok_super_sub' => 0, 'harga_modal' => 1000, 'harga_jual_dus' => 2000])->assertSessionHasNoErrors();
    expect($product->fresh()->harga_jual_dus)->toBe(2000)->and($product->fresh()->harga_jual_pack)->toBe(177)->and($product->fresh()->harga_jual_pcs)->toBe(31);
});

it('does not normalize unchanged stock when editing a three-level custom product name', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $unit = Satuan::create(['dus' => 1, 'pack' => 10, 'pcs' => 100, 'nama_dus' => 'Karung', 'nama_pack' => 'Ikat', 'nama_pcs' => 'Biji', 'custom_units' => true]);
    $product = Barang::create(['nama_barang' => 'Before name edit', 'id_satuan' => $unit->id, 'qtystok' => 2, 'stok_sub' => 25, 'stok_super_sub' => 0, 'harga_modal' => 1000, 'harga_jual_dus' => 2000, 'grand_total' => 2000]);
    $this->actingAs($user)->put('/barang/'.$product->id, ['id_satuan' => $unit->id, 'nama_barang' => 'After name edit', 'qtystok' => 2, 'stok_sub' => 25, 'stok_super_sub' => 0, 'harga_modal' => 1000, 'harga_jual_dus' => 2000])->assertSessionHasNoErrors();
    expect($product->fresh()->qtystok)->toBe(2)->and($product->fresh()->stok_sub)->toBe(25);
});

it('allows custom unit names with unused levels left empty', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $this->actingAs($user)->post('/satuan/store', [
        'dus' => 1, 'pack' => 10, 'pcs' => null,
        'nama_dus' => 'Karung', 'nama_pack' => 'Ikat', 'nama_pcs' => null,
        'custom_units' => 1,
    ])->assertRedirect('/satuan');
    $this->get('/satuan')->assertOk()->assertSee('Karung')->assertSee('Ikat');
    $this->assertDatabaseHas('satuans', ['nama_dus' => 'Karung', 'nama_pack' => 'Ikat', 'nama_pcs' => null]);
});

it('accepts step-by-step custom units while keeping cumulative stock and modal factors', function (int $middle, int $perMiddle, int $perLargest) {
    $user = User::factory()->create(['is_admin' => true]);
    $this->actingAs($user)->post('/satuan/store', [
        'custom_units' => 1, 'conversion_mode' => 'step', 'dus' => 1, 'nama_dus' => 'Dus',
        'pack' => $middle, 'nama_pack' => 'Renceng', 'pcs' => $perMiddle, 'nama_pcs' => 'Pcs',
    ])->assertSessionHasNoErrors();
    $unit = Satuan::firstOrFail();
    expect((int) $unit->pack)->toBe($middle)->and((int) $unit->pcs)->toBe($perLargest);
    $product = new Barang(['nama_barang' => 'Step test', 'qtystok' => 0, 'stok_sub' => 0, 'stok_super_sub' => $perLargest, 'harga_modal' => 10000]);
    $product->setRelation('satuan', $unit);
    expect($product->modalTotalForUnit('pcs', 1))->toBe((int) round(10000 / $perLargest));
    $product->normalizeStockToDus();
    expect($product->qtystok)->toBe(1)->and($product->stok_super_sub)->toBe(0);
})->with([[2, 10, 20], [3, 10, 30]]);

it('edits a used step unit without changing conversion, stock, or prices', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $unit = Satuan::create(['dus' => 1, 'pack' => 2, 'pcs' => 20, 'custom_units' => true, 'nama_dus' => 'Dus', 'nama_pack' => 'Renceng', 'nama_pcs' => 'Pcs']);
    $product = Barang::create(['nama_barang' => 'Step existing', 'id_satuan' => $unit->id, 'qtystok' => 2, 'stok_sub' => 1, 'stok_super_sub' => 4, 'harga_modal' => 10000, 'harga_jual_dus' => 12000, 'grand_total' => 20000]);
    $before = $product->fresh()->only(['qtystok', 'stok_sub', 'stok_super_sub', 'harga_modal', 'harga_jual_dus', 'grand_total']);
    $this->actingAs($user)->get('/satuan')->assertOk()->assertSee('value="10"', false);
    $this->put('/satuan/'.$unit->id, ['custom_units' => 1, 'conversion_mode' => 'step', 'dus' => 1, 'nama_dus' => 'Dus', 'pack' => 2, 'nama_pack' => 'Renceng', 'pcs' => 10, 'nama_pcs' => 'Pcs'])->assertSessionHasNoErrors();
    expect((int) $unit->fresh()->pcs)->toBe(20)->and($product->fresh()->only(array_keys($before)))->toBe($before);
    $this->from('/satuan')->put('/satuan/'.$unit->id, ['custom_units' => 1, 'conversion_mode' => 'step', 'dus' => 1, 'nama_dus' => 'Dus', 'pack' => 2, 'nama_pack' => 'Renceng', 'pcs' => 11, 'nama_pcs' => 'Pcs'])->assertSessionHasErrors('pcs');
    expect((int) $unit->fresh()->pcs)->toBe(20)->and($product->fresh()->only(array_keys($before)))->toBe($before);
});

it('preserves nondivisible legacy conversions on edits without guessing a step value', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $unit = Satuan::create(['dus' => 1, 'pack' => 3, 'pcs' => 10, 'custom_units' => true, 'nama_dus' => 'Dus', 'nama_pack' => 'Renceng', 'nama_pcs' => 'Pcs']);
    $this->actingAs($user)->get('/satuan')->assertOk()->assertSee('value="absolute"', false)->assertSee('value="10"', false);
    $this->put('/satuan/'.$unit->id, ['custom_units' => 1, 'conversion_mode' => 'absolute', 'dus' => 1, 'nama_dus' => 'Karton', 'pack' => 3, 'nama_pack' => 'Renceng', 'pcs' => 10, 'nama_pcs' => 'Pcs'])->assertSessionHasNoErrors();
    expect((int) $unit->fresh()->pack)->toBe(3)->and((int) $unit->fresh()->pcs)->toBe(10);
});

it('rejects step conversions exceeding the stored quantity range', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $this->actingAs($user)->from('/satuan')->post('/satuan/store', ['custom_units' => 1, 'conversion_mode' => 'step', 'dus' => 1, 'nama_dus' => 'Dus', 'pack' => 100000, 'nama_pack' => 'Renceng', 'pcs' => 100000, 'nama_pcs' => 'Pcs'])->assertSessionHasErrors('pcs');
    $this->assertDatabaseCount('satuans', 0);
});

it('treats the smallest unit as per largest when the middle unit is unused', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $this->actingAs($user)->post('/satuan/store', ['custom_units' => 1, 'conversion_mode' => 'step',
        'dus' => 1, 'nama_dus' => 'Karung', 'pack' => null, 'nama_pack' => null, 'pcs' => 10, 'nama_pcs' => 'Ikat'])->assertSessionHasNoErrors();
    $unit = Satuan::firstOrFail();
    expect($unit->pack)->toBeNull()->and((int) $unit->pcs)->toBe(10);
});

it('preserves all three legacy unit options even when an old conversion is empty', function () {
    $unit = Satuan::create(['dus' => 1, 'pack' => 10, 'pcs' => null]);
    expect(array_keys($unit->unitOptions()))->toBe(['dus', 'pack', 'pcs'])
        ->and($unit->labelFor('dus'))->toBe('Dus')
        ->and($unit->labelFor('pcs'))->toBe('Pcs');
});

it('allows renaming a legacy configuration without changing its existing largest quantity', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $unit = Satuan::create(['dus' => 2, 'pack' => 10, 'pcs' => 100]);
    $this->actingAs($user)->put('/satuan/'.$unit->id, [
        'custom_units' => 1, 'dus' => 2, 'nama_dus' => 'Karung',
        'pack' => 10, 'nama_pack' => 'Ikat', 'pcs' => 100, 'nama_pcs' => 'Pcs',
    ])->assertSessionHasNoErrors();
    expect($unit->fresh()->dus)->toBe(2)->and($unit->fresh()->labelFor('dus'))->toBe('Karung');
});

it('can rename a grandfathered legacy unit again when its conversion was already empty', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $unit = Satuan::create(['dus' => 1, 'pack' => 10, 'pcs' => null]);
    Barang::create(['nama_barang' => 'Legacy null conversion', 'id_satuan' => $unit->id, 'qtystok' => 2, 'stok_sub' => 0, 'stok_super_sub' => 0, 'harga_modal' => 100, 'harga_jual_dus' => 200, 'grand_total' => 200]);
    $payload = ['custom_units' => 1, 'dus' => 1, 'nama_dus' => 'Karung', 'pack' => 10, 'nama_pack' => 'Ikat', 'pcs' => null, 'nama_pcs' => 'Pcs'];
    $this->actingAs($user)->put('/satuan/'.$unit->id, $payload)->assertSessionHasNoErrors();
    $payload['nama_dus'] = 'Karton';
    $this->put('/satuan/'.$unit->id, $payload)->assertSessionHasNoErrors();
    expect($unit->fresh()->labelFor('dus'))->toBe('Karton')->and($unit->fresh()->pcs)->toBeNull();
});

it('rejects a named optional unit without a conversion quantity', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $this->actingAs($user)->from('/satuan')->post('/satuan/store', [
        'custom_units' => 1, 'dus' => 1, 'nama_dus' => 'Karung',
        'pack' => null, 'nama_pack' => 'Ikat', 'pcs' => null, 'nama_pcs' => null,
    ])->assertSessionHasErrors('pack');
    $this->assertDatabaseCount('satuans', 0);
});

it('does not change conversion quantities on a Satuan assigned to a product', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $unit = Satuan::create(['dus' => 1, 'pack' => 10, 'pcs' => 100]);
    Barang::create(['nama_barang' => 'Stock guard', 'id_satuan' => $unit->id, 'qtystok' => 2, 'stok_sub' => 1, 'stok_super_sub' => 0, 'harga_modal' => 100, 'harga_jual_dus' => 200, 'grand_total' => 200]);
    $this->actingAs($user)->from('/satuan')->put('/satuan/'.$unit->id, [
        'custom_units' => 1, 'dus' => 1, 'nama_dus' => 'Karung',
        'pack' => 12, 'nama_pack' => 'Ikat', 'pcs' => 120, 'nama_pcs' => 'Pcs',
    ])->assertSessionHasErrors('pack');
    expect($unit->fresh()->pack)->toBe(10)->and($unit->fresh()->pcs)->toBe(100);
});

it('prevents deleting a unit configuration used by a product', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $unit = Satuan::create(['dus' => 1, 'pack' => 10, 'pcs' => 100]);
    $barang = Barang::create(['nama_barang' => 'Stock guard', 'id_satuan' => $unit->id, 'qtystok' => 2, 'stok_sub' => 1, 'stok_super_sub' => 0, 'harga_modal' => 100, 'harga_jual_dus' => 200, 'grand_total' => 200]);
    $this->actingAs($user)->from('/satuan')->delete('/satuan/'.$unit->id)->assertSessionHasErrors();
    expect($barang->fresh()->id_satuan)->toBe($unit->id);
    $this->assertDatabaseHas('satuans', ['id' => $unit->id]);
});

it('shows the configured product unit names in Data Barang without changing quantities or prices', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $unit = Satuan::create(['dus' => 1, 'pack' => 10, 'pcs' => null, 'custom_units' => true, 'nama_dus' => 'Karung', 'nama_pack' => 'Ikat']);
    $barang = Barang::create(['nama_barang' => 'Custom product', 'id_satuan' => $unit->id, 'qtystok' => 2, 'stok_sub' => 1, 'stok_super_sub' => 0, 'harga_modal' => 100, 'harga_jual_dus' => 200, 'harga_jual_pack' => 20, 'grand_total' => 200]);
    $this->actingAs($user)->get('/barang')->assertOk()->assertSee('Custom product')->assertSee('Karung')->assertSee('Ikat');
    expect($barang->fresh()->qtystok)->toBe(2)->and($barang->fresh()->stok_sub)->toBe(1)->and($barang->fresh()->harga_jual_dus)->toBe(200);
});

it('blocks assigning equivalent custom unit names when loose stock exists', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $oldUnit = Satuan::create(['dus' => 1, 'pack' => 10, 'pcs' => 100]);
    $newUnit = Satuan::create(['dus' => 1, 'pack' => 10, 'pcs' => 100, 'custom_units' => true, 'nama_dus' => 'Karung', 'nama_pack' => 'Ikat', 'nama_pcs' => 'Biji']);
    $product = Barang::create(['nama_barang' => 'Existing stock', 'id_satuan' => $oldUnit->id, 'qtystok' => 2, 'stok_sub' => 25, 'stok_super_sub' => 0, 'harga_modal' => 1000, 'harga_jual_dus' => 2000, 'harga_jual_pack' => 177, 'harga_jual_pcs' => 31, 'grand_total' => 2000]);
    $this->actingAs($user)->put('/barang/'.$product->id, ['id_satuan' => $newUnit->id, 'nama_barang' => $product->nama_barang, 'qtystok' => 2, 'stok_sub' => 25, 'stok_super_sub' => 0, 'harga_modal' => 1000, 'harga_jual_dus' => 2000])->assertSessionHasErrors('id_satuan');
    $product->refresh();
    expect($product->id_satuan)->toBe($oldUnit->id)->and($product->qtystok)->toBe(2)->and($product->stok_sub)->toBe(25)
        ->and($product->harga_jual_dus)->toBe(2000)->and($product->harga_jual_pack)->toBe(177)->and($product->harga_jual_pcs)->toBe(31);
});

it('rejects incompatible unit conversions for a product with existing stock', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $oldUnit = Satuan::create(['dus' => 1, 'pack' => 10, 'pcs' => 100]);
    $newUnit = Satuan::create(['dus' => 1, 'pack' => 12, 'pcs' => 120, 'custom_units' => true, 'nama_dus' => 'Karung', 'nama_pack' => 'Ikat', 'nama_pcs' => 'Biji']);
    $product = Barang::create(['nama_barang' => 'Protected stock', 'id_satuan' => $oldUnit->id, 'qtystok' => 2, 'stok_sub' => 3, 'stok_super_sub' => 0, 'harga_modal' => 1000, 'harga_jual_dus' => 2000, 'harga_jual_pack' => 177, 'harga_jual_pcs' => 31, 'grand_total' => 2000]);
    $this->actingAs($user)->from('/barang')->put('/barang/'.$product->id, ['id_satuan' => $newUnit->id, 'nama_barang' => $product->nama_barang, 'qtystok' => 2, 'stok_sub' => 3, 'stok_super_sub' => 0, 'harga_modal' => 1000, 'harga_jual_dus' => 2000])->assertSessionHasErrors('id_satuan');
    $product->refresh();
    expect($product->id_satuan)->toBe($oldUnit->id)->and($product->qtystok)->toBe(2)->and($product->stok_sub)->toBe(3)->and($product->harga_jual_pack)->toBe(177);
});

it('allows changing conversion when only warehouse dus remain', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $old = Satuan::create(['dus' => 1, 'pack' => 2, 'pcs' => 80]);
    $new = Satuan::create(['dus' => 1, 'pack' => 4, 'pcs' => 40]);
    $product = Barang::create(['nama_barang' => 'Dus only', 'id_satuan' => $old->id, 'qtystok' => 2, 'stok_sub' => 0, 'stok_super_sub' => 0, 'harga_modal' => 1000, 'harga_jual_dus' => 2000, 'grand_total' => 2000]);
    $this->actingAs($user)->put('/barang/'.$product->id, ['id_satuan' => $new->id, 'nama_barang' => $product->nama_barang, 'qtystok' => 2, 'stok_sub' => 0, 'stok_super_sub' => 0, 'harga_modal' => 1000, 'harga_jual_dus' => 2000])->assertSessionHasNoErrors();
    expect($product->fresh()->id_satuan)->toBe($new->id)->and($product->fresh()->qtystok)->toBe(2);
});

it('blocks changing conversion when loose warehouse stock is submitted', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $old = Satuan::create(['dus' => 1, 'pack' => 2, 'pcs' => 80]);
    $new = Satuan::create(['dus' => 1, 'pack' => 4, 'pcs' => 40]);
    $product = Barang::create(['nama_barang' => 'Loose stock', 'id_satuan' => $old->id, 'qtystok' => 2, 'stok_sub' => 0, 'stok_super_sub' => 1, 'harga_modal' => 1000, 'harga_jual_dus' => 2000, 'grand_total' => 2000]);
    $this->actingAs($user)->from('/barang')->put('/barang/'.$product->id, ['id_satuan' => $new->id, 'nama_barang' => $product->nama_barang, 'qtystok' => 2, 'stok_sub' => 0, 'stok_super_sub' => 0, 'harga_modal' => 1000, 'harga_jual_dus' => 2000])->assertSessionHasErrors('id_satuan');
    expect($product->fresh()->id_satuan)->toBe($old->id)->and($product->fresh()->stok_super_sub)->toBe(1);
});

it('rejects stock entered into an unused custom unit', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $unit = Satuan::create(['dus' => 1, 'pack' => 10, 'pcs' => null, 'custom_units' => true, 'nama_dus' => 'Karung', 'nama_pack' => 'Ikat']);
    $this->actingAs($user)->from('/barang')->post('/barang/store', ['id_satuan' => $unit->id, 'nama_barang' => 'Invalid hidden stock', 'qtystok' => 0, 'stok_sub' => 0, 'stok_super_sub' => 1, 'harga_modal' => 1000, 'harga_jual_dus' => 2000])->assertSessionHasErrors('stok_super_sub');
    $this->assertDatabaseMissing('barangs', ['nama_barang' => 'Invalid hidden stock']);
});

it('renames a used custom unit without changing product stock or prices', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $unit = Satuan::create(['dus' => 1, 'pack' => 10, 'pcs' => 100, 'custom_units' => true, 'nama_dus' => 'Karung', 'nama_pack' => 'Ikat', 'nama_pcs' => 'Biji']);
    $product = Barang::create(['nama_barang' => 'Existing renamed unit', 'id_satuan' => $unit->id, 'qtystok' => 2, 'stok_sub' => 3, 'stok_super_sub' => 4, 'harga_modal' => 1000, 'harga_jual_dus' => 2000, 'harga_jual_pack' => 177, 'harga_jual_pcs' => 31, 'grand_total' => 2000]);
    $before = $product->fresh()->only(['qtystok', 'stok_sub', 'stok_super_sub', 'harga_modal', 'harga_jual_dus', 'harga_jual_pack', 'harga_jual_pcs', 'grand_total']);
    $this->actingAs($user)->put('/satuan/'.$unit->id, ['custom_units' => 1, 'dus' => 1, 'nama_dus' => 'Karton', 'pack' => 10, 'nama_pack' => 'Bundel', 'pcs' => 100, 'nama_pcs' => 'Biji'])->assertSessionHasNoErrors();
    expect($product->fresh()->only(array_keys($before)))->toBe($before)->and($unit->fresh()->labelFor('pack'))->toBe('Bundel');
});
