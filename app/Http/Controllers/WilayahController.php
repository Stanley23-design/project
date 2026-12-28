<?php

namespace App\Http\Controllers;

use App\Models\Wilayah;
use App\Models\Outlet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WilayahController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->search;

        $wilayahs = Wilayah::active()->when($search, function ($query) use ($search) {
            $query->where('nama_wilayah', 'like', "%{$search}%");
        })
            ->orderBy('id', 'desc')
            ->paginate(10)
            ->appends($request->all());

        return view('wilayah.index', compact('wilayahs', 'search'));
    }

    public function inactive(Request $request)
    {
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'selected_id' => 'nullable|integer|min:1', 'format' => 'nullable|in:options']);
        $query = Wilayah::where('is_active', false);
        if (($filters['format'] ?? null) === 'options') {
            return \App\Queries\SelectOptions::respond($request, $query, 'nama_wilayah', ['id', 'nama_wilayah']);
        }
        return view('components.inactive-master-rows', [
            'records' => $query->when($filters['selected_id'] ?? null, fn ($q, $id) => $q->whereKey($id))->when($filters['q'] ?? null, fn ($q, $term) => $q->where('nama_wilayah', 'like', '%'.$term.'%'))->latest('id')->simplePaginate(10, ['id', 'nama_wilayah'])->withQueryString(),
            'nameColumn' => 'nama_wilayah', 'nameHeading' => 'Nama Wilayah', 'activationRoute' => 'wilayah.aktivasi',
        ]);
    }

    public function updateActivation(Request $request, int $id)
    {
        $validated = $request->validate(['is_active' => 'required|boolean', 'from_inactive' => 'sometimes|boolean']);
        $active = (bool) $validated['is_active'];
        DB::transaction(function () use ($id, $active) {
            $region = Wilayah::lockForUpdate()->findOrFail($id);
            if (!$active && Outlet::active()->where('id_wilayah', $id)->exists()) {
                throw ValidationException::withMessages(['is_active' => 'Nonaktifkan semua outlet di wilayah ini terlebih dahulu.']);
            }
            $region->is_active = $active;
            $region->save();
        }, 3);

        return redirect()->route('wilayah.index', $request->boolean('from_inactive') ? ['show_nonaktif' => 1] : [])
            ->with('success', $active ? 'Wilayah berhasil diaktifkan kembali.' : 'Wilayah berhasil dinonaktifkan.');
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
