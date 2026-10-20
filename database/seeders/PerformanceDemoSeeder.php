<?php

namespace Database\Seeders;

use App\Models\Barang;
use App\Models\FinancialBalance;
use App\Models\JenisPembayaran;
use App\Models\Karyawan;
use App\Models\Outlet;
use App\Models\Pelunasan;
use App\Models\PenjualanSales;
use App\Models\Satuan;
use App\Models\StatusKaryawan;
use App\Models\StatusOutlet;
use App\Models\TblBarangkeluar;
use App\Models\User;
use App\Models\Wilayah;
use Carbon\Carbon;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PerformanceDemoSeeder extends Seeder
{
    use WithoutModelEvents;

    private const SALES_COUNT = 100;
    private const ROUTE_COUNT = 5;
    private const OUTLET_COUNT = 10;
    private const PRODUCT_COUNT = 5;

    public function run(): void
    {
        $startedAt = microtime(true);
        $existingCount = PenjualanSales::query()
            ->where('kd_nota_p', 'like', 'DEMO-PJS-%')
            ->count();

        if ($existingCount === self::SALES_COUNT) {
            $this->command?->info('100 transaksi DEMO sudah tersedia; seeder dilewati.');

            return;
        }

        if ($existingCount > 0) {
            throw new RuntimeException(
                "Ditemukan {$existingCount} transaksi DEMO parsial. Seeder dihentikan agar data tidak diduplikasi."
            );
        }

        DB::transaction(function () {
            $user = User::query()->orderBy('id')->first()
                ?? User::create([
                    'name' => 'Demo Administrator',
                    'username' => 'demo_admin',
                    'email' => 'demo-admin@pmdpos.local',
                    'password' => 'Demo12345!',
                    'is_admin' => true,
                ]);

            $wilayah = Wilayah::firstOrCreate([
                'nama_wilayah' => 'DEMO Wilayah Performance',
            ]);
            $statusOutlet = StatusOutlet::firstOrCreate([
                'nama_status_outlet' => 'Grosir',
            ]);
            $driverStatus = StatusKaryawan::firstOrCreate([
                'nama_status_karyawan' => 'driver',
            ]);
            $salesStatus = StatusKaryawan::firstOrCreate([
                'nama_status_karyawan' => 'sales',
            ]);
            $helperStatus = StatusKaryawan::firstOrCreate([
                'nama_status_karyawan' => 'helper',
            ]);

            $driver = Karyawan::firstOrCreate(
                ['nama_karyawan' => 'DEMO Driver Performance'],
                ['id_status_karyawan' => $driverStatus->id, 'no_telp' => '081900000001']
            );
            $salesPerson = Karyawan::firstOrCreate(
                ['nama_karyawan' => 'DEMO Sales Performance'],
                ['id_status_karyawan' => $salesStatus->id, 'no_telp' => '081900000002']
            );
            $helper = Karyawan::firstOrCreate(
                ['nama_karyawan' => 'DEMO Helper Performance'],
                ['id_status_karyawan' => $helperStatus->id, 'no_telp' => '081900000003']
            );

            $outlets = collect(range(1, self::OUTLET_COUNT))->map(function (int $number) use (
                $statusOutlet,
                $wilayah
            ) {
                return Outlet::firstOrCreate(
                    ['nama_outlet' => sprintf('DEMO Outlet %02d', $number)],
                    [
                        'id_status_outlet' => $statusOutlet->id,
                        'id_wilayah' => $wilayah->id,
                        'no_telp' => sprintf('08191000%04d', $number),
                    ]
                );
            })->values();

            $payments = collect(['Cash', 'Transfer', 'Kredit', 'Giro'])
                ->mapWithKeys(fn (string $name) => [
                    strtolower($name) => JenisPembayaran::firstOrCreate(['nama_jenis' => $name]),
                ]);

            $satuan = Satuan::firstOrCreate([
                'dus' => 1,
                'pack' => 12,
                'pcs' => 144,
            ]);
            $units = ['dus', 'pack', 'pcs', 'dus', 'pack'];
            $products = collect(range(1, self::PRODUCT_COUNT))->map(function (int $number) use (
                $satuan
            ) {
                $cost = 40000 + ($number * 5000);

                return Barang::firstOrCreate(
                    ['nama_barang' => sprintf('DEMO Produk Performance %02d', $number)],
                    [
                        'id_satuan' => $satuan->id,
                        'qtystok' => 10000,
                        'stok_sub' => 20000,
                        'stok_super_sub' => 50000,
                        'harga_modal' => $cost,
                        'harga_jual_dus' => $cost + 20000,
                        'harga_jual_pack' => (int) round(($cost + 20000) / 10),
                        'harga_jual_pcs' => (int) round(($cost + 20000) / 100),
                        'grand_total' => 10000 * $cost,
                    ]
                );
            })->values();

            $specifications = $this->buildSpecifications($products, $units);

            foreach (range(1, self::ROUTE_COUNT) as $routeNumber) {
                $routeDate = now()->startOfDay()->subDays(self::ROUTE_COUNT - $routeNumber + 7)
                    ->setTime(8, 0);
                $closedAt = $routeDate->copy()->setTime(18, 0);
                $routeCode = sprintf('DEMO-BK-%04d', $routeNumber);
                $routeSpecs = $specifications->where('route_number', $routeNumber)->values();
                $usageByProduct = collect(range(0, self::PRODUCT_COUNT - 1))
                    ->mapWithKeys(fn (int $index) => [
                        $index => $routeSpecs->sum(function (array $spec) use ($index) {
                            $normal = collect($spec['items'])
                                ->where('product_index', $index)
                                ->sum('qty');
                            $bonus = collect($spec['bonuses'])
                                ->where('product_index', $index)
                                ->sum('qty');

                            return $normal + $bonus;
                        }),
                    ]);

                $route = TblBarangkeluar::create([
                    'NO_NOTA_K' => 900000 + $routeNumber,
                    'KD_NOTA_K' => $routeCode,
                    'ID_WILAYAH' => $wilayah->id,
                    'ID_ADMIN' => $user->id,
                    'ID_SUPIR' => $driver->id,
                    'ID_SALES' => $salesPerson->id,
                    'ID_HELPER' => $helper->id,
                    'CATATAN' => 'Data dummy untuk pengujian 100 transaksi.',
                    'TGL_TRANSAKSI' => $routeDate->toDateString(),
                    'WKT_TRANSAKSI' => $routeDate->format('H:i:s'),
                    'UANG_TITIPAN' => 0,
                    'NO_PLAT' => sprintf('DD %04d DM', 9000 + $routeNumber),
                    'CLOSING' => TblBarangkeluar::STATUS_SUDAH_CLOSING,
                    'INFO_BARANGKELUAR' => [],
                    'BIAYA_OPERASIONAL' => [[
                        'komponen' => 'Solar DEMO',
                        'harga' => 250000,
                    ]],
                    'SISA_STOK' => [],
                    'CLOSED_AT' => $closedAt,
                    'CLOSED_BY' => $user->id,
                ]);

                $routeLines = collect();
                foreach ($products as $productIndex => $product) {
                    $unit = $units[$productIndex];
                    $qty = (int) $usageByProduct->get($productIndex, 0);
                    $routeLines[$productIndex] = $route->items()->create([
                        'KD_NOTA_K' => $routeCode,
                        'ID_BARANG' => $product->id,
                        'QTY' => $qty,
                        'SISA_QTY' => 0,
                        'PHYSICAL_QTY' => 0,
                        'JENIS' => $unit,
                        'NAMA_SATUAN' => strtoupper($unit),
                        'INFO_BARANG' => ['nama_barang' => $product->nama_barang],
                        'RETURNED_AT' => $closedAt,
                    ]);
                }

                $route->update([
                    'INFO_BARANGKELUAR' => $routeLines->map(function ($line) {
                        return [
                            'item_id' => $line->id,
                            'barang_id' => $line->ID_BARANG,
                            'nama_barang' => $line->INFO_BARANG['nama_barang'] ?? '-',
                            'qty' => (int) $line->QTY,
                            'jenis' => strtolower($line->JENIS),
                            'satuan' => $line->NAMA_SATUAN,
                        ];
                    })->values()->all(),
                    'SISA_STOK' => $routeLines->map(function ($line) {
                        return [
                            'item_id' => $line->id,
                            'barang_id' => $line->ID_BARANG,
                            'nama_barang' => $line->INFO_BARANG['nama_barang'] ?? '-',
                            'qty' => 0,
                            'jenis' => strtolower($line->JENIS),
                            'satuan' => $line->NAMA_SATUAN,
                        ];
                    })->values()->all(),
                ]);

                foreach ($routeSpecs as $spec) {
                    $this->createSale(
                        $spec,
                        $route,
                        $routeLines,
                        $products,
                        $units,
                        $outlets,
                        $payments,
                        $user,
                        $wilayah,
                        $driver,
                        $salesPerson,
                        $helper,
                        $routeDate
                    );
                }
            }
        }, 3);

        $duration = number_format(microtime(true) - $startedAt, 2);
        $this->command?->info(
            "100 transaksi Penjualan Sales DEMO beserta data terkait dibuat dalam {$duration} detik."
        );
    }

    private function buildSpecifications($products, array $units)
    {
        return collect(range(1, self::SALES_COUNT))->map(function (int $number) use (
            $products,
            $units
        ) {
            $firstIndex = ($number - 1) % self::PRODUCT_COUNT;
            $secondIndex = ($number + 1) % self::PRODUCT_COUNT;
            $bonusIndex = ($number + 2) % self::PRODUCT_COUNT;
            $payment = ['cash', 'transfer', 'kredit', 'giro'][($number - 1) % 4];
            $items = [
                $this->lineSpecification($products[$firstIndex], $units[$firstIndex], $firstIndex, 1 + ($number % 4), $number),
                $this->lineSpecification($products[$secondIndex], $units[$secondIndex], $secondIndex, 1 + (($number + 1) % 3), $number + 1),
            ];

            return [
                'number' => $number,
                'route_number' => intdiv($number - 1, 20) + 1,
                'payment' => $payment,
                'items' => $items,
                'bonuses' => $number % 10 === 0
                    ? [['product_index' => $bonusIndex, 'qty' => 1]]
                    : [],
            ];
        });
    }

    private function lineSpecification(
        Barang $product,
        string $unit,
        int $productIndex,
        int $qty,
        int $seed
    ): array {
        $price = $product->sellingPriceForUnit($unit);
        $discRp = $seed % 7 === 0
            ? match ($unit) {
                'dus' => 1000,
                'pack' => 100,
                default => 10,
            }
            : 0;
        $discOne = $seed % 5 === 0 ? 5.0 : 0.0;
        $discTwo = $seed % 9 === 0 ? 2.0 : 0.0;
        $base = $qty * $price;
        $discountOneValue = (int) round($base * $discOne / 100);
        $afterDiscountOne = max(0, $base - $discountOneValue);
        $discountTwoValue = (int) round($afterDiscountOne * $discTwo / 100);
        $discountRupiahValue = $discRp * $qty;

        return [
            'product_index' => $productIndex,
            'qty' => $qty,
            'harga_jual' => $price,
            'disc_rp' => $discRp,
            'disc_1' => $discOne,
            'disc_2' => $discTwo,
            'nilai_disc_rp' => $discountRupiahValue,
            'nilai_disc_1' => $discountOneValue,
            'nilai_disc_2' => $discountTwoValue,
            'total_harga' => max(
                0,
                $afterDiscountOne - $discountTwoValue - $discountRupiahValue
            ),
        ];
    }

    private function createSale(
        array $spec,
        TblBarangkeluar $route,
        $routeLines,
        $products,
        array $units,
        $outlets,
        $payments,
        User $user,
        Wilayah $wilayah,
        Karyawan $driver,
        Karyawan $salesPerson,
        Karyawan $helper,
        Carbon $routeDate
    ): void {
        $number = $spec['number'];
        $saleDate = $routeDate->copy()
            ->addMinutes(20 + (($number - 1) % 20) * 25);
        $outlet = $outlets[($number - 1) % $outlets->count()];
        $payment = $payments[$spec['payment']];
        $subtotal = (int) collect($spec['items'])->sum('total_harga');
        $invoiceDiscount = $number % 8 === 0 ? min(1000, $subtotal) : 0;
        $ppn = $number % 6 === 0 ? 11.0 : 0.0;
        $afterDiscount = max(0, $subtotal - $invoiceDiscount);
        $ppnValue = (int) round($afterDiscount * $ppn / 100);
        $total = $afterDiscount + $ppnValue;
        $isImmediatePayment = in_array($spec['payment'], ['cash', 'transfer'], true);
        $dueDate = match ($spec['payment']) {
            'kredit' => $saleDate->copy()->addDays(30),
            'giro' => $saleDate->copy()->addDays(14),
            default => null,
        };

        $sale = PenjualanSales::create([
            'kd_nota_p' => sprintf('DEMO-PJS-%06d', $number),
            'barang_keluar_id' => $route->id,
            'kd_nota_k' => $route->KD_NOTA_K,
            'outlet_id' => $outlet->id,
            'user_id' => $user->id,
            'nama_user' => $user->name,
            'wilayah_id' => $wilayah->id,
            'supir_id' => $driver->id,
            'sales_id' => $salesPerson->id,
            'helper_id' => $helper->id,
            'jenis_pembayaran_id' => $payment->id,
            'tanggal_penjualan' => $saleDate,
            'subtotal' => $subtotal,
            'diskon_potongan' => $invoiceDiscount,
            'ppn' => $ppn,
            'nilai_ppn' => $ppnValue,
            'total_bayar' => $total,
            'intensif' => $isImmediatePayment ? 1.5 : 1.0,
            'tgl_cairkredit' => $spec['payment'] === 'kredit' ? $dueDate : null,
            'tgl_cairgiro' => $spec['payment'] === 'giro' ? $dueDate : null,
            'tgl_lunas' => $isImmediatePayment ? $saleDate->copy()->addMinutes(5) : null,
            'sts_lunas' => $isImmediatePayment,
            'sts_batal' => false,
            'sts_hold' => false,
            'sts_pajak' => $ppn > 0,
            'sts_kirim' => 1,
            'keterangan' => 'Data dummy performance test.',
            'info_penjualan' => [
                'barang_keluar' => ['kode' => $route->KD_NOTA_K],
                'outlet' => ['nama_outlet' => $outlet->nama_outlet],
                'payment' => ['nama_jenis' => $payment->nama_jenis],
            ],
        ]);

        foreach ($spec['items'] as $itemSpec) {
            $productIndex = $itemSpec['product_index'];
            $product = $products[$productIndex];
            $line = $routeLines[$productIndex];
            $sale->items()->create([
                'barang_keluar_item_id' => $line->id,
                'barang_id' => $product->id,
                'qty' => $itemSpec['qty'],
                'jenis' => $units[$productIndex],
                'nama_satuan' => strtoupper($units[$productIndex]),
                'harga_jual' => $itemSpec['harga_jual'],
                'disc_rp' => $itemSpec['disc_rp'],
                'disc_1' => $itemSpec['disc_1'],
                'disc_2' => $itemSpec['disc_2'],
                'nilai_disc_rp' => $itemSpec['nilai_disc_rp'],
                'nilai_disc_1' => $itemSpec['nilai_disc_1'],
                'nilai_disc_2' => $itemSpec['nilai_disc_2'],
                'total_harga' => $itemSpec['total_harga'],
                'info_barang' => ['nama_barang' => $product->nama_barang],
            ]);
        }

        foreach ($spec['bonuses'] as $bonusSpec) {
            $productIndex = $bonusSpec['product_index'];
            $product = $products[$productIndex];
            $line = $routeLines[$productIndex];
            $sale->bonuses()->create([
                'barang_keluar_item_id' => $line->id,
                'barang_id' => $product->id,
                'qty' => $bonusSpec['qty'],
                'jenis' => $units[$productIndex],
                'nama_satuan' => strtoupper($units[$productIndex]),
                'harga_snapshot' => $product->harga_modal,
                'total_nilai' => $product->harga_modal * $bonusSpec['qty'],
                'info_barang' => ['nama_barang' => $product->nama_barang],
            ]);
        }

        if (!$isImmediatePayment) {
            $isPartial = $spec['payment'] === 'giro';
            $paidAmount = $isPartial ? (int) floor($total / 2) : 0;
            $remaining = $total - $paidAmount;
            $balance = FinancialBalance::create([
                'account_type' => FinancialBalance::TYPE_RECEIVABLE,
                'source_type' => FinancialBalance::SOURCE_ROUTE_SALE,
                'source_id' => $sale->id,
                'source_code' => $sale->kd_nota_p,
                'outlet_id' => $outlet->id,
                'party_name' => $outlet->nama_outlet,
                'transaction_date' => $saleDate,
                'due_date' => $dueDate,
                'payment_type' => $payment->nama_jenis,
                'original_amount' => $total,
                'paid_amount' => $paidAmount,
                'deduction_amount' => 0,
                'remaining_amount' => $remaining,
                'status' => $isPartial
                    ? FinancialBalance::STATUS_PARTIAL
                    : FinancialBalance::STATUS_UNPAID,
                'source_snapshot' => [
                    'kode' => $sale->kd_nota_p,
                    'outlet' => $outlet->nama_outlet,
                ],
            ]);

            if ($paidAmount > 0) {
                Pelunasan::create([
                    'kode_pelunasan' => sprintf('DEMO-PL-%06d', $number),
                    'financial_balance_id' => $balance->id,
                    'account_type' => FinancialBalance::TYPE_RECEIVABLE,
                    'user_id' => $user->id,
                    'nama_user' => $user->name,
                    'tanggal_pelunasan' => $saleDate->copy()->addDays(3),
                    'metode' => 'transfer',
                    'total_bayar' => $paidAmount,
                    'saldo_sebelum' => $total,
                    'saldo_sesudah' => $remaining,
                    'pelunasan_penuh' => false,
                    'status' => Pelunasan::STATUS_POSTED,
                    'keterangan' => 'Pelunasan parsial data dummy.',
                ]);
            }
        }
    }
}
