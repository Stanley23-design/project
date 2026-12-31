<?php

namespace App\Http\Controllers;

use App\Models\Satuan;
use App\Models\Barang;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CustomSatuanController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->search;

        $satuans = Satuan::when($search, function ($query) use ($search) {
                $query->where('dus', 'like', "%{$search}%")
                      ->orWhere('pack', 'like', "%{$search}%")
                      ->orWhere('pcs', 'like', "%{$search}%")
                      ->orWhere('nama_dus', 'like', "%{$search}%")
                      ->orWhere('nama_pack', 'like', "%{$search}%")
                      ->orWhere('nama_pcs', 'like', "%{$search}%");
            })
            ->orderBy('id', 'desc')
            ->paginate(10)
            ->appends($request->all());

        return view('satuan.custom', compact('satuans', 'search'));
    }

    public function store(Request $request)
    {
        $validated = $this->validatedUnit($request);

        Satuan::create($validated);

        return redirect()->route('satuan.index')
            ->with('success', '✅ Data satuan berhasil ditambahkan.');
    }

    public function edit($id)
    {
        $satuan = Satuan::findOrFail($id);

        return response()->json($satuan);
    }

    public function update(Request $request, $id)
    {
        DB::transaction(function () use ($request, $id) {
            $satuan = Satuan::lockForUpdate()->findOrFail($id);
            $validated = $this->validatedUnit($request, $satuan);
            if (Barang::where('id_satuan', $satuan->id)->exists()) {
                foreach (['dus', 'pack', 'pcs'] as $key) {
                    if (($validated[$key] ?? null) != $satuan->{$key}) {
                        throw ValidationException::withMessages([$key => 'Konversi tidak dapat diubah karena satuan sudah digunakan oleh barang.']);
                    }
                    if (!empty($validated['custom_units']) && array_key_exists('nama_'.$key, $validated)
                        && trim((string) $validated['nama_'.$key]) === '' && isset($satuan->unitOptions()[$key])) {
                        throw ValidationException::withMessages(['nama_'.$key => 'Satuan tidak dapat dinonaktifkan karena sudah digunakan oleh barang.']);
                    }
                }
            }
            $satuan->update($validated);
        }, 3);

        return redirect()->route('satuan.index')
            ->with('success', '✅ Data satuan berhasil diperbarui.');
    }

    public function destroy($id)
    {
        DB::transaction(function () use ($id) {
            $satuan = Satuan::lockForUpdate()->findOrFail($id);
            if (Barang::where('id_satuan', $satuan->id)->exists()) {
                throw ValidationException::withMessages(['satuan' => 'Satuan tidak dapat dihapus karena masih digunakan oleh barang.']);
            }
            $satuan->delete();
        }, 3);

        return redirect()->route('satuan.index')
            ->with('success', '🗑️ Data satuan berhasil dihapus.');
    }

    private function validatedUnit(Request $request, ?Satuan $existing = null): array
    {
        $custom = $request->boolean('custom_units');
        $rules = [
            'dus' => 'nullable|integer|min:1', 'pack' => 'nullable|integer|min:1', 'pcs' => 'nullable|integer|min:1',
        ];
        if (!$custom) {
            return $request->validate($rules);
        }
        $rules += ['nama_dus' => 'required|string|max:50', 'nama_pack' => 'nullable|string|max:50', 'nama_pcs' => 'nullable|string|max:50', 'conversion_mode' => 'nullable|in:step,absolute'];
        $rules['pack'] = 'nullable|integer|min:1|max:4294967295';
        $rules['pcs'] = 'nullable|integer|min:1|max:4294967295';
        $validator = Validator::make($request->all(), $rules);
        $validator->after(function ($validator) use ($request, $existing) {
            $legacyBaseUnchanged = $existing && !$existing->custom_units && $existing->dus !== null
                && (int) $request->input('dus') === (int) $existing->dus;
            if ((int) $request->input('dus') !== 1 && !$legacyBaseUnchanged) {
                $validator->errors()->add('dus', 'Jumlah satuan terbesar harus 1.');
            }
            $seen = [];
            foreach (['dus', 'pack', 'pcs'] as $key) {
                $name = trim((string) $request->input('nama_'.$key));
                $quantity = $request->input($key);
                $legacyNull = $existing && $existing->{$key} === null && ($quantity === null || $quantity === '')
                    && (!$existing->custom_units || trim((string) $existing->{'nama_'.$key}) !== '');
                if ($key !== 'dus' && !$legacyNull && (($name === '') !== ($quantity === null || $quantity === ''))) {
                    $validator->errors()->add($name === '' ? 'nama_'.$key : $key, 'Nama dan jumlah satuan harus diisi bersama.');
                }
                if ($name !== '') {
                    $normalized = mb_strtolower($name);
                    if (isset($seen[$normalized])) {
                        $validator->errors()->add('nama_'.$key, 'Nama satuan tidak boleh sama.');
                    }
                    $seen[$normalized] = true;
                }
            }
            $pack = (int) $request->input('pack');
            $pcs = (int) $request->input('pcs');
            $step = $request->input('conversion_mode') === 'step';
            if ($step && $pack > 0 && $pcs > 0 && $pack > intdiv(4294967295, $pcs)) {
                $validator->errors()->add('pcs', 'Jumlah satuan terkecil per satuan terbesar terlalu besar.');
            }
            $oldPairUnchanged = $existing && $pack === (int) $existing->pack && $pcs === (int) $existing->pcs;
            if (!$step && $pack > 0 && $pcs > 0 && $pcs % $pack !== 0 && !$oldPairUnchanged) {
                $validator->errors()->add('pcs', 'Jumlah satuan terkecil harus habis dibagi satuan tengah.');
            }
        });
        $validated = $validator->validate();
        if (($validated['conversion_mode'] ?? null) === 'step' && !empty($validated['pack']) && !empty($validated['pcs'])) {
            $validated['pcs'] = (int) $validated['pack'] * (int) $validated['pcs'];
        }
        unset($validated['conversion_mode']);
        foreach (['dus', 'pack', 'pcs'] as $key) {
            $validated['nama_'.$key] = trim((string) ($validated['nama_'.$key] ?? '')) ?: null;
        }
        $validated['custom_units'] = true;
        return $validated;
    }
}
