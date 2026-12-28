<?php

namespace App\Http\Controllers;

use App\Models\Outlet;
use App\Models\StatusOutlet;
use App\Models\Wilayah;
use Illuminate\Http\Request;
use App\Services\MasterDataUsage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OutletController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->search;

        $outlets = Outlet::active()->with(['statusOutlet', 'wilayah'])
            ->when($search, fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('nama_outlet', 'like', "%{$search}%")
                      ->orWhereHas('statusOutlet', function ($q) use ($search) {
                          $q->where('nama_status_outlet', 'like', "%{$search}%");
                      })
                      ->orWhereHas('wilayah', function ($q) use ($search) {
                          $q->where('nama_wilayah', 'like', "%{$search}%");
                      });
            }))
            ->orderBy('id', 'desc')
            ->paginate(10)
            ->appends($request->all());

        return view('outlet.nama', compact('outlets', 'search'));
    }

    public function inactive(Request $request)
    {
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'selected_id' => 'nullable|integer|min:1', 'format' => 'nullable|in:options']);
        $query = Outlet::where('is_active', false);
        if (($filters['format'] ?? null) === 'options') {
            return \App\Queries\SelectOptions::respond($request, $query, 'nama_outlet', ['id', 'nama_outlet']);
        }
        return view('components.inactive-master-rows', [
            'records' => $query->when($filters['selected_id'] ?? null, fn ($q, $id) => $q->whereKey($id))->when($filters['q'] ?? null, fn ($q, $term) => $q->where('nama_outlet', 'like', '%'.$term.'%'))->latest('id')->simplePaginate(10, ['id', 'nama_outlet'])->withQueryString(),
            'nameColumn' => 'nama_outlet',
            'nameHeading' => 'Nama Outlet',
            'activationRoute' => 'outlet.aktivasi',
        ]);
    }

    public function updateActivation(Request $request, int $id)
    {
        $validated = $request->validate(['is_active' => 'required|boolean', 'from_inactive' => 'sometimes|boolean']);
        $active = (bool) $validated['is_active'];
        DB::transaction(function () use ($id, $active) {
            $regionId = Outlet::findOrFail($id)->id_wilayah;
            $region = Wilayah::lockForUpdate()->findOrFail($regionId);
            $outlet = Outlet::lockForUpdate()->findOrFail($id);
            if ($active && (!$region->is_active || $outlet->id_wilayah != $regionId)) {
                throw ValidationException::withMessages(['is_active' => 'Aktifkan wilayah outlet terlebih dahulu.']);
            }
            $outlet->is_active = $active;
            $outlet->save();
        }, 3);

        return redirect()->route('outlet.index', $request->boolean('from_inactive') ? ['show_nonaktif' => 1] : [])
            ->with('success', $active ? 'Outlet berhasil diaktifkan kembali.' : 'Outlet berhasil dinonaktifkan.');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama_outlet' => 'required|string|max:255',
            'id_status_outlet' => 'required|exists:status_outlets,id',
            'id_wilayah' => 'required|exists:wilayahs,id',
            'no_telp' => 'required|string|max:20',
        ]);

        DB::transaction(function () use ($validated) {
            $this->lockActiveWilayah($validated['id_wilayah']);
            Outlet::create($validated);
        }, 3);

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

        DB::transaction(function () use ($id, $validated) {
            $this->lockActiveWilayah($validated['id_wilayah']);
            Outlet::lockForUpdate()->findOrFail($id)->update($validated);
        }, 3);

        return redirect()->route('outlet.index')
            ->with('success', '✅ Data outlet berhasil diperbarui.');
    }

    public function destroy($id)
    {
        DB::transaction(function () use ($id) {
            $outlet = Outlet::lockForUpdate()->findOrFail($id);
            if (MasterDataUsage::outletHasHistory($outlet)) {
                throw ValidationException::withMessages(['outlet' => 'Outlet memiliki riwayat transaksi. Gunakan Nonaktifkan.']);
            }
            $outlet->delete();
        });

        return redirect()->route('outlet.index')
            ->with('success', '🗑️ Data outlet berhasil dihapus.');
    }

    private function lockActiveWilayah($id): void
    {
        $region = Wilayah::lockForUpdate()->findOrFail($id);
        if (!$region->is_active) {
            throw ValidationException::withMessages(['id_wilayah' => 'Wilayah tidak aktif.']);
        }
    }
}
