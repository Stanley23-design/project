<?php

namespace App\Http\Controllers;

use App\Models\Wilayah;
use Illuminate\Http\Request;

class WilayahController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->search;

        $wilayahs = Wilayah::when($search, function ($query) use ($search) {
            $query->where('nama_wilayah', 'like', "%{$search}%");
        })
            ->orderBy('id', 'desc')
            ->paginate(10)
            ->appends($request->all());

        return view('wilayah.index', compact('wilayahs', 'search'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama_wilayah' => 'required|string|max:255',
        ]);

        Wilayah::create($validated);

        return redirect()->route('wilayah.index')
            ->with('success', '✅ Data wilayah berhasil ditambahkan.');
    }

    public function edit($id)
    {
        $wilayah = Wilayah::findOrFail($id);

        return response()->json($wilayah);
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'nama_wilayah' => 'required|string|max:255',
        ]);

        $wilayah = Wilayah::findOrFail($id);

        $wilayah->update($validated);

        return redirect()->route('wilayah.index')
            ->with('success', '✅ Data wilayah berhasil diperbarui.');
    }

    public function destroy($id)
    {
        $wilayah = Wilayah::findOrFail($id);

        $wilayah->delete();

        return redirect()->route('wilayah.index')
            ->with('success', '🗑️ Data wilayah berhasil dihapus.');
    }
}
