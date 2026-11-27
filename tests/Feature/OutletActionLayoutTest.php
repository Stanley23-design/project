<?php

use App\Models\Outlet;
use App\Models\StatusOutlet;
use App\Models\User;
use App\Models\Wilayah;

it('renders outlet actions as equally stretched small buttons without changing their targets', function () {
    $outlet = Outlet::create([
        'nama_outlet' => 'Outlet Action Layout Test',
        'id_status_outlet' => StatusOutlet::create(['nama_status_outlet' => 'Layout Status'])->id,
        'id_wilayah' => Wilayah::create(['nama_wilayah' => 'Layout Wilayah'])->id,
        'no_telp' => '0000000',
    ]);
    $html = $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get(route('outlet.index'))->assertOk()->getContent();

    $document = new DOMDocument();
    $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $actions = $xpath->query('//table/tbody/tr[td[normalize-space()="Outlet Action Layout Test"]]/td[last()]/div')->item(0);
    expect($actions)->toBeInstanceOf(DOMElement::class);
    $containerClasses = preg_split('/\s+/', trim($actions->getAttribute('class')));
    expect($containerClasses)->toContain('outlet-actions', 'd-flex', 'flex-column', 'align-items-stretch', 'gap-1');

    $buttons = $xpath->query('.//button', $actions);
    expect($buttons->length)->toBe(3);
    $expectedLabels = ['Edit', 'Nonaktifkan', 'Hapus'];
    foreach ($buttons as $index => $button) {
        expect(trim($button->textContent))->toBe($expectedLabels[$index])
            ->and(preg_split('/\s+/', trim($button->getAttribute('class'))))
            ->toContain('btn', 'btn-sm', 'w-100', 'text-nowrap');
    }

    expect($buttons->item(0)->getAttribute('data-bs-target'))->toBe('#editModal'.$outlet->id);
    $forms = $xpath->query('.//form', $actions);
    expect($forms->length)->toBe(2)
        ->and($forms->item(0)->getAttribute('action'))->toBe(route('outlet.aktivasi', $outlet->id))
        ->and($forms->item(1)->getAttribute('action'))->toBe(route('outlet.destroy', $outlet->id))
        ->and($xpath->query('.//input[@name="_method"]', $forms->item(0))->item(0)->getAttribute('value'))->toBe('PATCH')
        ->and($xpath->query('.//input[@name="_method"]', $forms->item(1))->item(0)->getAttribute('value'))->toBe('DELETE');
});
