<x-app-layout>

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-primary mb-0">Input Kekurangan Barang</h2>
        </div>
        <a href="{{ route('kekurangan_barang.index') }}" class="btn btn-outline-primary">Daftar Kekurangan</a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger shadow-sm">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-secondary text-white fw-semibold">Pilih Barang Keluar</div>
        <div class="card-body">
            <form action="{{ route('kekurangan_barang.create') }}" method="GET" class="row g-3 align-items-end">
                <div class="col-lg-9">
                    <label class="form-label">Kode Barang Keluar</label>
                    <select name="barang_keluar_id" class="form-select" required>
                        <option value="">-- Pilih transaksi yang belum closing --</option>
                        @foreach($routes as $route)
                            <option value="{{ $route->id }}" @selected((string) request('barang_keluar_id') === (string) $route->id)>
                                {{ $route->KD_NOTA_K }} — {{ $route->sales?->nama_karyawan ?? 'Tanpa Sales' }}
                                — {{ $route->wilayah?->nama_wilayah ?? '-' }}
                                — {{ $route->TGL_TRANSAKSI?->format('d/m/Y') }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-3 d-grid">
                    <button type="submit" class="btn btn-primary">Muat Barang</button>
                </div>
            </form>
        </div>
    </div>

    @if($selectedRoute)
        <form action="{{ route('kekurangan_barang.store') }}" method="POST" id="shortageForm">
            @csrf
            <input type="hidden" name="barang_keluar_id" value="{{ $selectedRoute->id }}">

            <div class="card shadow border-0 mb-4">
                <div class="card-header bg-primary text-white fw-semibold">Informasi Kekurangan</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-lg-4">
                            <label class="form-label">Kode Kekurangan</label>
                            <input type="text" class="form-control" value="{{ $kodeKekurangan }}" readonly>
                        </div>
                        <div class="col-lg-4">
                            <label class="form-label">Barang Keluar</label>
                            <input type="text" class="form-control" value="{{ $selectedRoute->KD_NOTA_K }}" readonly>
                        </div>
                        <div class="col-lg-4">
                            <label class="form-label">Tanggal Transaksi</label>
                            <input type="datetime-local" name="tanggal_rekonsiliasi" class="form-control"
                                value="{{ old('tanggal_rekonsiliasi', now()->format('Y-m-d\TH:i')) }}" required>
                        </div>
                        <div class="col-lg-3">
                            <label class="form-label">Sales</label>
                            <input type="text" class="form-control" value="{{ $selectedRoute->sales?->nama_karyawan ?? '-' }}" readonly>
                        </div>
                        <div class="col-lg-3">
                            <label class="form-label">Supir</label>
                            <input type="text" class="form-control" value="{{ $selectedRoute->supir?->nama_karyawan ?? '-' }}" readonly>
                        </div>
                        <div class="col-lg-3">
                            <label class="form-label">Helper</label>
                            <input type="text" class="form-control" value="{{ $selectedRoute->helper?->nama_karyawan ?? '-' }}" readonly>
                        </div>
                        <div class="col-lg-3">
                            <label class="form-label">Wilayah</label>
                            <input type="text" class="form-control" value="{{ $selectedRoute->wilayah?->nama_wilayah ?? '-' }}" readonly>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Catatan</label>
                            <textarea name="catatan" class="form-control" rows="2" placeholder="Alasan/keterangan koreksi kekurangan">{{ old('catatan') }}</textarea>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card shadow border-0 mb-4">
                <div class="card-header bg-info text-white fw-semibold">Barang yang Kurang</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-dark">
                                <tr class="text-center">
                                    <th class="text-start">Nama Barang</th>
                                    <th>Barang Keluar</th>
                                    <th>Sisa Sistem</th>
                                    <th>Fisik Tercatat</th>
                                    <th style="width:180px">Jumlah Kurang</th>
                                    <th>Satuan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($selectedRoute->items as $index => $item)
                                    @php
                                        $physical = $item->PHYSICAL_QTY === null ? (int) $item->SISA_QTY : (int) $item->PHYSICAL_QTY;
                                    @endphp
                                    <tr class="text-center">
                                        <td class="text-start fw-semibold">{{ $item->barang?->nama_barang ?? ($item->INFO_BARANG['nama_barang'] ?? '-') }}</td>
                                        <td>{{ $item->QTY }}</td>
                                        <td>{{ $item->SISA_QTY }}</td>
                                        <td>{{ $physical }}</td>
                                        <td>
                                            <input type="hidden" name="items[{{ $index }}][item_id]" value="{{ $item->id }}">
                                            <input type="number" name="items[{{ $index }}][qty]"
                                                value="{{ old("items.$index.qty", 0) }}"
                                                min="0" max="{{ $physical }}" class="form-control text-center shortage-qty" required>
                                        </td>
                                        <td>{{ strtoupper($item->NAMA_SATUAN ?: $item->JENIS) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <span class="text-muted">Stok gudang otomatis dikurangi sesuai jumlah koreksi manual.</span>
                    <button type="submit" class="btn btn-primary">Simpan Kekurangan</button>
                </div>
            </div>
        </form>
    @endif
</div>

<script>
const shortageForm = document.getElementById('shortageForm');
if (shortageForm) {
    shortageForm.addEventListener('submit', function (event) {
        const total = Array.from(document.querySelectorAll('.shortage-qty'))
            .reduce((sum, input) => sum + parseInt(input.value || '0', 10), 0);
        if (total <= 0) {
            event.preventDefault();
            alert('Masukkan minimal satu jumlah barang yang kurang.');
            return;
        }
        if (!confirm('Simpan kekurangan manual dan sesuaikan stok gudang?')) event.preventDefault();
    });
}
</script>

</x-app-layout>
