<?php

namespace App\Http\Controllers;

use App\Models\Karyawan;
use App\Models\StatusKaryawan;
use Illuminate\Http\Request;

class KaryawanController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->search;

        $karyawans = Karyawan::with('statusKaryawan')
            ->when($search, function ($query) use ($search) {
                $query->where('nama_karyawan', 'like', "%{$search}%")
                      ->orWhereHas('statusKaryawan', function ($q) use ($search) {
                          $q->where('nama_status_karyawan', 'like', "%{$search}%");
                      });
            })
            ->orderBy('id', 'desc')
            ->paginate(10)
            ->appends($request->all());

        return view('karyawan.nama', compact('karyawans', 'search'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama_karyawan' => 'required|string|max:255',
            'id_status_karyawan' => 'required|exists:status_karyawans,id',
            'no_telp' => 'required|string|max:20',
            'tanggal_bergabung' => 'required|date',
        ]);

        Karyawan::create($validated);

        return redirect()->route('karyawan.index')
            ->with('success', '✅ Data karyawan berhasil ditambahkan.');
    }

    public function edit($id)
    {
        $karyawan = Karyawan::with('statusKaryawan')->findOrFail($id);

        return response()->json($karyawan);
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'nama_karyawan' => 'required|string|max:255',
            'id_status_karyawan' => 'required|exists:status_karyawans,id',
            'no_telp' => 'required|string|max:20',
            'tanggal_bergabung' => 'required|date',
        ]);

        $karyawan = Karyawan::findOrFail($id);

        $karyawan->update($validated);

        return redirect()->route('karyawan.index')
            ->with('success', '✅ Data karyawan berhasil diperbarui.');
    }

    public function destroy($id)
    {
        $karyawan = Karyawan::findOrFail($id);

        $karyawan->delete();

        return redirect()->route('karyawan.index')
            ->with('success', '🗑️ Data karyawan berhasil dihapus.');
    }
}
