<?php

namespace App\Http\Controllers;

use App\Models\Satuan;
use Illuminate\Http\Request;

class SatuanController extends Controller
{
    public function index(Request $request)
    {
        if (config('features.custom_units', false)) {
            return app(CustomSatuanController::class)->index($request);
        }
        $search = $request->search;

        $satuans = Satuan::when($search, function ($query) use ($search) {
                $query->where('dus', 'like', "%{$search}%")
                      ->orWhere('pack', 'like', "%{$search}%")
                      ->orWhere('pcs', 'like', "%{$search}%");
            })
            ->orderBy('id', 'desc')
            ->paginate(10)
            ->appends($request->all());

        return view('satuan.index', compact('satuans', 'search'));
    }

    public function store(Request $request)
    {
        if (config('features.custom_units', false)) {
            return app(CustomSatuanController::class)->store($request);
        }
        $validated = $request->validate([
            'dus' => 'nullable|integer|min:1',
            'pack' => 'nullable|integer|min:1',
            'pcs' => 'nullable|integer|min:1',
        ]);

        Satuan::create($validated);

        return redirect()->route('satuan.index')
            ->with('success', '✅ Data satuan berhasil ditambahkan.');
    }

    public function edit($id)
    {
        if (config('features.custom_units', false)) {
            return app(CustomSatuanController::class)->edit($id);
        }
        $satuan = Satuan::findOrFail($id);

        return response()->json($satuan);
    }

    public function update(Request $request, $id)
    {
        if (config('features.custom_units', false)) {
            return app(CustomSatuanController::class)->update($request, $id);
        }
        $validated = $request->validate([
            'dus' => 'nullable|integer|min:1',
            'pack' => 'nullable|integer|min:1',
            'pcs' => 'nullable|integer|min:1',
        ]);

        $satuan = Satuan::findOrFail($id);

        $satuan->update($validated);

        return redirect()->route('satuan.index')
            ->with('success', '✅ Data satuan berhasil diperbarui.');
    }

    public function destroy($id)
    {
        if (config('features.custom_units', false)) {
            return app(CustomSatuanController::class)->destroy($id);
        }
        $satuan = Satuan::findOrFail($id);

        $satuan->delete();

        return redirect()->route('satuan.index')
            ->with('success', '🗑️ Data satuan berhasil dihapus.');
    }
}
