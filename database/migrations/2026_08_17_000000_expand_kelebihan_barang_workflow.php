<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tbl_kelebihanbarang', function (Blueprint $table) {
            $table->unsignedBigInteger('BARANG_KELUAR_ID')->nullable()->after('id');
            $table->unsignedBigInteger('ID_ADMIN')->nullable()->after('KD_NOTA_K');
            $table->date('TGL_TRANSAKSI')->nullable()->after('ID_ADMIN');
            $table->time('WKT_TRANSAKSI')->nullable()->after('TGL_TRANSAKSI');
            $table->timestamp('TGL_KEMBALI')->nullable()->after('WKT_TRANSAKSI');
            $table->unsignedTinyInteger('STS')->default(0)->after('TGL_KEMBALI');
            $table->boolean('STS_BATAL')->default(false)->after('STS');
            $table->text('CATATAN')->nullable()->after('STS_BATAL');
            $table->timestamp('CANCELLED_AT')->nullable()->after('CATATAN');
            $table->unsignedBigInteger('CANCELLED_BY')->nullable()->after('CANCELLED_AT');

            $table->foreign('BARANG_KELUAR_ID', 'kelebihan_barang_keluar_fk')
                ->references('id')->on('tbl_barangkeluar')->nullOnDelete();
            $table->foreign('ID_ADMIN', 'kelebihan_admin_fk')
                ->references('id')->on('users')->nullOnDelete();
            $table->foreign('CANCELLED_BY', 'kelebihan_cancelled_by_fk')
                ->references('id')->on('users')->nullOnDelete();
            $table->index(['STS', 'STS_BATAL'], 'kelebihan_status_index');
            $table->index('TGL_TRANSAKSI', 'kelebihan_tanggal_index');
        });

        Schema::create('tbl_keranjang_kelebihanbarang', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('KELEBIHAN_BARANG_ID');
            $table->unsignedBigInteger('BARANG_KELUAR_ITEM_ID')->nullable();
            $table->string('KD_NOTA_KB', 30)->index();
            $table->string('KD_NOTA_K', 30)->nullable()->index();
            $table->unsignedBigInteger('ID_BARANG')->nullable();
            $table->unsignedInteger('QTY');
            $table->string('JENIS', 20);
            $table->string('NAMA_SATUAN', 100);
            $table->json('INFO_BARANG')->nullable();
            $table->timestamps();

            $table->foreign('KELEBIHAN_BARANG_ID', 'kelebihan_item_header_fk')
                ->references('id')->on('tbl_kelebihanbarang')->cascadeOnDelete();
            $table->foreign('BARANG_KELUAR_ITEM_ID', 'kelebihan_item_route_item_fk')
                ->references('id')->on('tbl_keranjangbarangkeluar')->nullOnDelete();
            $table->foreign('ID_BARANG', 'kelebihan_item_barang_fk')
                ->references('id')->on('barangs')->nullOnDelete();
            $table->unique(
                ['KELEBIHAN_BARANG_ID', 'BARANG_KELUAR_ITEM_ID'],
                'kelebihan_header_route_item_unique'
            );
        });

        Schema::create('tbl_proseskelebihanbarang', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('KELEBIHAN_BARANG_ID');
            $table->string('KD_NOTA_KB', 30)->index();
            $table->unsignedBigInteger('ID_ADMIN')->nullable();
            $table->date('TGL_TRANSAKSI');
            $table->time('WKT_TRANSAKSI');
            $table->text('CATATAN')->nullable();
            $table->boolean('STS_BATAL')->default(false);
            $table->timestamp('CANCELLED_AT')->nullable();
            $table->unsignedBigInteger('CANCELLED_BY')->nullable();
            $table->timestamps();

            $table->foreign('KELEBIHAN_BARANG_ID', 'proses_kelebihan_header_fk')
                ->references('id')->on('tbl_kelebihanbarang')->cascadeOnDelete();
            $table->foreign('ID_ADMIN', 'proses_kelebihan_admin_fk')
                ->references('id')->on('users')->nullOnDelete();
            $table->foreign('CANCELLED_BY', 'proses_kelebihan_cancelled_by_fk')
                ->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('tbl_keranjangproseskelebihan', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('PROSES_KELEBIHAN_ID');
            $table->unsignedBigInteger('KELEBIHAN_BARANG_ITEM_ID')->nullable();
            $table->string('KD_NOTA_KB', 30)->index();
            $table->unsignedBigInteger('ID_BARANG')->nullable();
            $table->string('NAMA_BARANG');
            $table->string('NAMA_SATUAN', 100);
            $table->unsignedInteger('QTY');
            $table->string('JENIS', 20);
            $table->text('CATATAN')->nullable();
            $table->unsignedTinyInteger('STS')->default(1);
            $table->timestamps();

            $table->foreign('PROSES_KELEBIHAN_ID', 'proses_kelebihan_item_process_fk')
                ->references('id')->on('tbl_proseskelebihanbarang')->cascadeOnDelete();
            $table->foreign('KELEBIHAN_BARANG_ITEM_ID', 'proses_kelebihan_item_source_fk')
                ->references('id')->on('tbl_keranjang_kelebihanbarang')->nullOnDelete();
            $table->foreign('ID_BARANG', 'proses_kelebihan_item_barang_fk')
                ->references('id')->on('barangs')->nullOnDelete();
        });

        $this->backfillExistingTransactions();
    }

    private function backfillExistingTransactions(): void
    {
        DB::table('tbl_kelebihanbarang')
            ->orderBy('id')
            ->get()
            ->each(function ($header) {
                $route = $header->KD_NOTA_K
                    ? DB::table('tbl_barangkeluar')->where('KD_NOTA_K', $header->KD_NOTA_K)->first()
                    : null;
                $createdAt = $header->created_at ? date_create($header->created_at) : now();
                if ($createdAt === false) {
                    $createdAt = now();
                }

                DB::table('tbl_kelebihanbarang')->where('id', $header->id)->update([
                    'BARANG_KELUAR_ID' => $route?->id,
                    'TGL_TRANSAKSI' => $createdAt->format('Y-m-d'),
                    'WKT_TRANSAKSI' => $createdAt->format('H:i:s'),
                ]);

                $items = $header->INFO_KELEBIHANBARANG;
                if (is_string($items)) {
                    $items = json_decode($items, true);
                }
                if (! is_array($items)) {
                    return;
                }

                foreach ($items as $item) {
                    $name = $item['nama_barang'] ?? null;
                    $unit = strtolower((string) ($item['jenis'] ?? 'dus'));
                    $routeItem = null;

                    if ($route && $name) {
                        $routeItem = DB::table('tbl_keranjangbarangkeluar as route_items')
                            ->leftJoin('barangs', 'barangs.id', '=', 'route_items.ID_BARANG')
                            ->where('route_items.BARANG_KELUAR_ID', $route->id)
                            ->whereRaw('LOWER(route_items.JENIS) = ?', [$unit])
                            ->where('barangs.nama_barang', $name)
                            ->select('route_items.*')
                            ->first();
                    }

                    DB::table('tbl_keranjang_kelebihanbarang')->insert([
                        'KELEBIHAN_BARANG_ID' => $header->id,
                        'BARANG_KELUAR_ITEM_ID' => $routeItem?->id,
                        'KD_NOTA_KB' => $header->KD_NOTA_KB,
                        'KD_NOTA_K' => $header->KD_NOTA_K,
                        'ID_BARANG' => $routeItem?->ID_BARANG ?? ($item['barang_id'] ?? null),
                        'QTY' => max(0, (int) ($item['qty'] ?? 0)),
                        'JENIS' => $unit,
                        'NAMA_SATUAN' => strtoupper($unit),
                        'INFO_BARANG' => json_encode(['nama_barang' => $name ?? '-']),
                        'created_at' => $header->created_at ?? now(),
                        'updated_at' => now(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_keranjangproseskelebihan');
        Schema::dropIfExists('tbl_proseskelebihanbarang');
        Schema::dropIfExists('tbl_keranjang_kelebihanbarang');

        Schema::table('tbl_kelebihanbarang', function (Blueprint $table) {
            $table->dropForeign('kelebihan_barang_keluar_fk');
            $table->dropForeign('kelebihan_admin_fk');
            $table->dropForeign('kelebihan_cancelled_by_fk');
            $table->dropIndex('kelebihan_status_index');
            $table->dropIndex('kelebihan_tanggal_index');
            $table->dropColumn([
                'BARANG_KELUAR_ID',
                'ID_ADMIN',
                'TGL_TRANSAKSI',
                'WKT_TRANSAKSI',
                'TGL_KEMBALI',
                'STS',
                'STS_BATAL',
                'CATATAN',
                'CANCELLED_AT',
                'CANCELLED_BY',
            ]);
        });
    }
};
