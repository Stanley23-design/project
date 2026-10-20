<x-app-layout>
    <style>
        .stock-history-table th,
        .stock-history-table td {
            white-space: nowrap;
            vertical-align: middle;
        }

        .stock-history-table .stock-history-name {
            white-space: normal;
            min-width: 220px;
        }

        .stock-history-table .stock-history-money {
            text-align: right;
            white-space: nowrap;
        }

        .stock-history-filter #barang_id + .select2-container {
            width: 100% !important;
        }

        .stock-history-filter #barang_id + .select2-container .select2-selection--single {
            height: 38px;
            border: 2px solid #6c757d;
            border-radius: .375rem;
            display: flex;
            align-items: center;
            box-sizing: border-box;
        }

        .stock-history-filter #barang_id + .select2-container .select2-selection__rendered {
            line-height: 1.5;
            padding: .375rem 2.25rem .375rem .75rem;
        }

        .stock-history-filter #barang_id + .select2-container .select2-selection__arrow {
            height: 100%;
            right: .5rem;
        }

    </style>

    <div class="container py-5">
        <div class="mb-4">
            <h2 class="fw-bold text-primary mb-1">📦 Kartu Stok</h2>
        </div>

        <div class="card shadow-sm border-0 mb-4 stock-history-filter">
            <div class="card-header bg-secondary text-white fw-bold">Filter Riwayat Stok</div>
            <div class="card-body">
                <form action="{{ route('barang.stock_history') }}" method="GET">
                    <div class="row g-3 align-items-end">
                        <div class="col-12 col-lg-4">
                            <label for="barang_id" class="form-label">Nama Barang</label>
                            <select id="barang_id" name="barang_id" class="form-select">
                                <option value="">-- Semua Barang --</option>
                                @foreach($barangs as $barang)
                                    <option value="{{ $barang->id }}" @selected((string) ($filters['barang_id'] ?? '') === (string) $barang->id)>
                                        {{ $barang->nama_barang }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-12 col-md-4 col-lg-2">
                            <label for="from" class="form-label">Dari Tanggal</label>
                            <input id="from" type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="form-control">
                        </div>

                        <div class="col-12 col-md-4 col-lg-2">
                            <label for="to" class="form-label">Sampai Tanggal</label>
                            <input id="to" type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="form-control">
                        </div>

                        <div class="col-12 col-md-4 col-lg-2">
                            <label for="perPage" class="form-label">Per Halaman</label>
                            <select id="perPage" name="per_page" class="form-select">
                                @foreach([5, 10, 25, 50] as $size)
                                    <option value="{{ $size }}" @selected((int) ($filters['per_page'] ?? 10) === $size)>{{ $size }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-12 col-lg-2 d-grid gap-2">
                            <button type="submit" class="btn btn-primary flex-grow-1">Lihat Riwayat</button>
                            <a href="{{ route('barang.stock_history') }}" class="btn btn-outline-secondary">Reset</a>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="card shadow border-0">
            <div class="card-header bg-primary text-white fw-bold">Log Perubahan Data Barang</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover table-striped align-middle mb-0 stock-history-table">
                        <thead class="table-dark">
                            <tr class="text-center">
                                <th>Tanggal</th>
                                <th class="stock-history-name">Nama Barang</th>
                                <th>Jenis Satuan</th>
                                <th>Qty</th>
                                <th>Kode Nota</th>
                                <th>Status</th>
                                <th class="stock-history-money">Total Harga</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($rows as $row)
                                <tr>
                                    <td>{{ $row['date']->format('d/m/Y H:i') }}</td>
                                    <td class="stock-history-name">{{ $row['nama_barang'] }}</td>
                                    <td class="text-center">{{ $row['jenis_satuan'] }}</td>
                                    <td class="text-center">{{ number_format($row['qty'], 0, ',', '.') }}</td>
                                    <td class="font-monospace">{{ $row['kode_nota'] }}</td>
                                    <td class="text-center">
                                        <span class="badge {{ $row['status'] === 'Masuk' ? 'bg-success' : 'bg-danger' }}">
                                            {{ $row['status'] }}
                                        </span>
                                    </td>
                                    <td class="stock-history-money">Rp {{ number_format($row['total_harga'], 0, ',', '.') }},-</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-5">
                                        Belum ada riwayat perubahan stok untuk periode yang dipilih.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            {{ $rows->onEachSide(1)->links('pagination.master-data') }}
        </div>
    </div>

    <link href="{{ asset('vendor/select2/css/select2.min.css') }}" rel="stylesheet">
    <script src="{{ asset('vendor/jquery/jquery-3.7.1.min.js') }}"></script>
    <script src="{{ asset('vendor/select2/js/select2.min.js') }}"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.jQuery && jQuery.fn.select2) {
                jQuery('#barang_id').select2({
                    placeholder: '-- Semua Barang --',
                    allowClear: true,
                    minimumResultsForSearch: 0,
                    width: '100%'
                });
            }
        });
    </script>
</x-app-layout>
