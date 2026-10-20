<?php

namespace App\Http\Controllers;

use App\Models\JenisPembayaran;
use Illuminate\Http\Request;

class JenisPembayaranController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->search;

        $jenisPembayarans = JenisPembayaran::when($search, function ($query) use ($search) {
            $query->where('nama_jenis', 'like', "%{$search}%");
        })
            ->orderBy('id', 'desc')
            ->paginate(10)
            ->appends($request->all());

        return view('jenispembayaran.index', compact('jenisPembayarans', 'search'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama_jenis' => 'required|string|max:255|unique:jenis_pembayarans,nama_jenis',
        ]);

        JenisPembayaran::create($validated);

        return redirect()->route('jenispembayaran.index')
            ->with('success', '✅ Data jenis pembayaran berhasil ditambahkan.');
    }

    public function edit($id)
    {
        $jenisPembayaran = JenisPembayaran::findOrFail($id);

        return response()->json($jenisPembayaran);
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'nama_jenis' => 'required|string|max:255|unique:jenis_pembayarans,nama_jenis,' . $id,
        ]);

        $jenisPembayaran = JenisPembayaran::findOrFail($id);

        $jenisPembayaran->update($validated);

        return redirect()->route('jenispembayaran.index')
            ->with('success', '✅ Data jenis pembayaran berhasil diperbarui.');
    }

    public function destroy($id)
    {
        $jenisPembayaran = JenisPembayaran::findOrFail($id);

        $jenisPembayaran->delete();

        return redirect()->route('jenispembayaran.index')
            ->with('success', '🗑️ Data jenis pembayaran berhasil dihapus.');
    }
}
