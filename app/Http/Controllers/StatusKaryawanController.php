<?php

namespace App\Http\Controllers;

use App\Models\StatusKaryawan;
use Illuminate\Http\Request;

class StatusKaryawanController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->search;

        $statusKaryawans = StatusKaryawan::when($search, function ($query) use ($search) {
            $query->where('nama_status_karyawan', 'like', "%{$search}%");
        })
            ->orderBy('id', 'desc')
            ->paginate(10)
            ->appends($request->all());

        return view('karyawan.status_karyawan', compact('statusKaryawans', 'search'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama_status_karyawan' => 'required|string|max:255',
        ]);

        StatusKaryawan::create($validated);

        return redirect()->route('status_karyawan.index')
            ->with('success', '✅ Data status karyawan berhasil ditambahkan.');
    }

    public function edit($id)
    {
        $statusKaryawan = StatusKaryawan::findOrFail($id);

        return response()->json($statusKaryawan);
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'nama_status_karyawan' => 'required|string|max:255',
        ]);

        $statusKaryawan = StatusKaryawan::findOrFail($id);

        $statusKaryawan->update($validated);

        return redirect()->route('status_karyawan.index')
            ->with('success', '✅ Data status karyawan berhasil diperbarui.');
    }

    public function destroy($id)
    {
        $statusKaryawan = StatusKaryawan::findOrFail($id);

        $statusKaryawan->delete();

        return redirect()->route('status_karyawan.index')
            ->with('success', '🗑️ Data status karyawan berhasil dihapus.');
    }
}
