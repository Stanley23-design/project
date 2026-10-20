<?php

namespace App\Http\Controllers;

use App\Models\StatusOutlet;
use Illuminate\Http\Request;

class StatusOutletController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->search;

        $statusOutlets = StatusOutlet::when($search, function ($query) use ($search) {
            $query->where('nama_status_outlet', 'like', "%{$search}%");
        })
            ->orderBy('id', 'desc')
            ->paginate(10)
            ->appends($request->all());

        return view('outlet.status', compact('statusOutlets', 'search'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama_status_outlet' => 'required|string|max:255',
        ]);

        StatusOutlet::create($validated);

        return redirect()->route('status_outlet.index')
            ->with('success', '✅ Data status outlet berhasil ditambahkan.');
    }

    public function edit($id)
    {
        $statusOutlet = StatusOutlet::findOrFail($id);

        return response()->json($statusOutlet);
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'nama_status_outlet' => 'required|string|max:255',
        ]);

        $statusOutlet = StatusOutlet::findOrFail($id);

        $statusOutlet->update($validated);

        return redirect()->route('status_outlet.index')
            ->with('success', '✅ Data status outlet berhasil diperbarui.');
    }

    public function destroy($id)
    {
        $statusOutlet = StatusOutlet::findOrFail($id);

        $statusOutlet->delete();

        return redirect()->route('status_outlet.index')
            ->with('success', '🗑️ Data status outlet berhasil dihapus.');
    }
}
