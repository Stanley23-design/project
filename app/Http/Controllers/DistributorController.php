<?php

namespace App\Http\Controllers;

use App\Models\Distributor;
use Illuminate\Http\Request;

class DistributorController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->search;

        $distributors = Distributor::when($search, function ($query) use ($search) {
                $query->where('nama_distributor', 'like', "%{$search}%")
                      ->orWhere('no_telp', 'like', "%{$search}%");
            })
            ->orderBy('id', 'desc')
            ->paginate(10)
            ->appends($request->all());

        return view('distributor.index', compact('distributors', 'search'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama_distributor' => 'required|string|max:255',
            'no_telp' => 'nullable|string|max:20',
        ]);

        Distributor::create($validated);

        return redirect()->route('distributor.index')
            ->with('success', '✅ Data distributor berhasil ditambahkan.');
    }

    public function edit($id)
    {
        $distributor = Distributor::findOrFail($id);

        return response()->json($distributor);
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'nama_distributor' => 'required|string|max:255',
            'no_telp' => 'nullable|string|max:20',
        ]);

        $distributor = Distributor::findOrFail($id);

        $distributor->update($validated);

        return redirect()->route('distributor.index')
            ->with('success', '✅ Data distributor berhasil diperbarui.');
    }

    public function destroy($id)
    {
        $distributor = Distributor::findOrFail($id);

        $distributor->delete();

        return redirect()->route('distributor.index')
            ->with('success', '🗑️ Data distributor berhasil dihapus.');
    }
}
