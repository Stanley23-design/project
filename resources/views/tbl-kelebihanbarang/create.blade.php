<x-app-layout>
<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold text-primary mb-0">Input Kelebihan Barang</h2>
        </div>
        <a href="{{ route('tbl_kelebihanbarang.index') }}" class="btn btn-secondary">Rekap Kelebihan</a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger shadow-sm">
            <strong>Mohon perbaiki input berikut:</strong>
            <ul class="mb-0 mt-2">
                @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('tbl_kelebihanbarang.store') }}" method="POST" id="formKelebihanBarang">
        @csrf
        <div class="row g-4">
            <div class="col-xl-4">
                <div class="card shadow border-0 h-100">
                    <div class="card-header bg-primary text-white fw-semibold">Informasi Transaksi</div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label">Kode Kelebihan Barang</label>
                            <input type="text" class="form-control" value="{{ $kdNotaKb }}" readonly>
                            <small class="text-muted">Kode final dikunci kembali saat penyimpanan.</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Tanggal Transaksi</label>
                            <input type="date" name="tanggal_transaksi" class="form-control"
                                   value="{{ old('tanggal_transaksi', now()->toDateString()) }}" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Kode Barang Keluar</label>
                            <select name="barang_keluar_id" class="form-select" id="barangKeluarSelect" required>
                                <option value="">-- Pilih Barang Keluar --</option>
                                @foreach($barangKeluars as $barangKeluar)
                                    <option value="{{ $barangKeluar->id }}"
                                        @selected((int) old('barang_keluar_id', $selectedRouteId) === $barangKeluar->id)>
                                        {{ $barangKeluar->KD_NOTA_K }}
                                        @if($barangKeluar->sales) — {{ $barangKeluar->sales->nama_karyawan }} @endif
                                        @if($barangKeluar->wilayah) / {{ $barangKeluar->wilayah->nama_wilayah }} @endif
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Catatan Umum</label>
                            <textarea name="catatan" class="form-control" rows="3"
                                      placeholder="Contoh: selisih ditemukan saat bongkar kendaraan">{{ old('catatan') }}</textarea>
                        </div>
                        <div class="d-grid gap-2">
                            <button type="button" class="btn btn-primary" id="btnLoadBarangKeluar">Muat Barang Keluar</button>
                            <button type="button" class="btn btn-outline-secondary" id="btnReset">Reset</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-8">
                <div class="card shadow border-0 mb-4">
                    <div class="card-header bg-white fw-semibold">Informasi Rute</div>
                    <div class="card-body">
                        <div class="row g-3">
                            @foreach([
                                'infoTanggalTransaksi' => 'Tanggal Barang Keluar',
                                'infoNamaSales' => 'Sales',
                                'infoNamaSupir' => 'Supir',
                                'infoNamaHelper' => 'Helper',
                                'infoWilayah' => 'Wilayah',
                                'infoNoPlatMobil' => 'No. Plat',
                                'infoStatusClosing' => 'Status Closing',
                            ] as $id => $label)
                                <div class="col-md-6 col-lg-4">
                                    <small class="text-muted d-block">{{ $label }}</small>
                                    <span class="fw-semibold" id="{{ $id }}">-</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="card shadow border-0">
                    <div class="card-header bg-success text-white fw-semibold">Detail Barang Lebih</div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-dark">
                                    <tr class="text-center">
                                        <th class="text-start">Nama Barang</th>
                                        <th>Barang Keluar</th>
                                        <th>Sisa Sistem</th>
                                        <th>Fisik Tercatat</th>
                                        <th style="min-width:150px">Jumlah Lebih</th>
                                        <th>Satuan</th>
                                    </tr>
                                </thead>
                                <tbody id="itemsBody">
                                    <tr><td colspan="6" class="text-center text-muted py-5">Pilih Barang Keluar untuk memuat barang.</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <small class="text-muted">Stok utama belum berubah saat data disimpan. Gunakan proses <strong>Kembali Stok</strong> di halaman detail.</small>
                        <button type="submit" class="btn btn-success px-4" id="btnSubmit" disabled>Simpan Kelebihan</button>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
(function () {
    const select = document.getElementById('barangKeluarSelect');
    const itemsBody = document.getElementById('itemsBody');
    const submitButton = document.getElementById('btnSubmit');
    const form = document.getElementById('formKelebihanBarang');
    const infoIds = [
        'infoTanggalTransaksi', 'infoNamaSales', 'infoNamaSupir', 'infoNamaHelper',
        'infoWilayah', 'infoNoPlatMobil', 'infoStatusClosing'
    ];

    function clearView(message = 'Pilih Barang Keluar untuk memuat barang.') {
        infoIds.forEach(id => document.getElementById(id).textContent = '-');
        itemsBody.innerHTML = `<tr><td colspan="6" class="text-center text-muted py-5">${message}</td></tr>`;
        submitButton.disabled = true;
    }

    function renderItems(items) {
        if (!items.length) {
            clearView('Barang Keluar ini tidak memiliki detail barang.');
            return;
        }

        itemsBody.innerHTML = '';
        items.forEach((item, index) => {
            const row = document.createElement('tr');
            row.className = 'text-center';
            row.innerHTML = `
                <td class="text-start fw-semibold"></td>
                <td>${item.qty}</td>
                <td>${item.sisa_qty}</td>
                <td>${item.physical_qty === null ? '-' : item.physical_qty}</td>
                <td>
                    <input type="hidden" name="items[${index}][item_id]" value="${item.item_id}">
                    <input type="number" name="items[${index}][qty]" class="form-control text-center excess-qty"
                           value="0" min="0" max="1000000" required>
                </td>
                <td>${item.satuan || item.jenis.toUpperCase()}</td>`;
            row.children[0].textContent = item.nama_barang;
            itemsBody.appendChild(row);
        });
        submitButton.disabled = false;
    }

    async function loadRoute() {
        if (!select.value) {
            clearView();
            return;
        }
        clearView('Memuat data Barang Keluar...');
        try {
            const url = new URL(@json(route('tbl_kelebihanbarang.getBarangKeluar')), window.location.origin);
            url.searchParams.set('barang_keluar_id', select.value);
            const response = await fetch(url, {headers: {'Accept': 'application/json'}});
            if (!response.ok) throw new Error('Data Barang Keluar tidak dapat dimuat.');
            const data = await response.json();
            document.getElementById('infoTanggalTransaksi').textContent = data.tanggal_transaksi;
            document.getElementById('infoNamaSales').textContent = data.nama_sales;
            document.getElementById('infoNamaSupir').textContent = data.nama_supir;
            document.getElementById('infoNamaHelper').textContent = data.nama_helper;
            document.getElementById('infoWilayah').textContent = data.wilayah;
            document.getElementById('infoNoPlatMobil').textContent = data.no_plat_mobil;
            document.getElementById('infoStatusClosing').textContent = data.status_closing;
            renderItems(data.items || []);
        } catch (error) {
            clearView(error.message);
        }
    }

    document.getElementById('btnLoadBarangKeluar').addEventListener('click', loadRoute);
    select.addEventListener('change', loadRoute);
    document.getElementById('btnReset').addEventListener('click', function () {
        select.value = '';
        clearView();
    });
    form.addEventListener('submit', function (event) {
        const total = [...document.querySelectorAll('.excess-qty')]
            .reduce((sum, input) => sum + (parseInt(input.value, 10) || 0), 0);
        if (total <= 0) {
            event.preventDefault();
            alert('Masukkan minimal satu jumlah barang yang lebih.');
        }
    });

    if (select.value) loadRoute();
})();
</script>
</x-app-layout>
