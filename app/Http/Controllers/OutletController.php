<?php

namespace App\Http\Controllers;

use App\Models\Outlet;
use App\Models\StatusOutlet;
use App\Models\Wilayah;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class OutletController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->search;

        $outlets = Outlet::with(['statusOutlet', 'wilayah'])
            ->when($search, function ($query) use ($search) {
                $query->where('nama_outlet', 'like', "%{$search}%")
                      ->orWhereHas('statusOutlet', function ($q) use ($search) {
                          $q->where('nama_status_outlet', 'like', "%{$search}%");
                      })
                      ->orWhereHas('wilayah', function ($q) use ($search) {
                          $q->where('nama_wilayah', 'like', "%{$search}%");
                      });
            })
            ->orderBy('id', 'desc')
            ->paginate(10)
            ->appends($request->all());

        return view('outlet.nama', compact('outlets', 'search'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama_outlet' => 'required|string|max:255',
            'id_status_outlet' => 'required|exists:status_outlets,id',
            'id_wilayah' => 'required|exists:wilayahs,id',
            'no_telp' => 'required|string|max:20',
        ]);

        Outlet::create($validated);

        return redirect()->route('outlet.index')
            ->with('success', '✅ Data outlet berhasil ditambahkan.');
    }

    public function edit($id)
    {
        $outlet = Outlet::with(['statusOutlet', 'wilayah'])->findOrFail($id);

        return response()->json($outlet);
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'nama_outlet' => 'required|string|max:255',
            'id_status_outlet' => 'required|exists:status_outlets,id',
            'id_wilayah' => 'required|exists:wilayahs,id',
            'no_telp' => 'required|string|max:20',
        ]);

        $outlet = Outlet::findOrFail($id);

        $outlet->update($validated);

        return redirect()->route('outlet.index')
            ->with('success', '✅ Data outlet berhasil diperbarui.');
    }

    public function destroy($id)
    {
        $outlet = Outlet::findOrFail($id);

        $outlet->delete();

        return redirect()->route('outlet.index')
            ->with('success', '🗑️ Data outlet berhasil dihapus.');
    }
}
