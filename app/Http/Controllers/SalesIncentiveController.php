<?php

namespace App\Http\Controllers;

use App\Models\Karyawan;
use App\Models\SalesIncentiveEarning;
use App\Models\SalesIncentiveSetting;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SalesIncentiveController extends Controller
{
    public function settings()
    {
        return view('sales-incentive.settings', [
            'setting' => SalesIncentiveSetting::current(),
        ]);
    }

    public function updateSettings(Request $request)
    {
        $validated = $request->validate([
            'cash_transfer_percent' => 'required|numeric|min:0|max:100',
            'credit_giro_percent' => 'required|numeric|min:0|max:100',
            'office_cash_transfer_percent' => 'required|numeric|min:0|max:100',
            'office_credit_giro_percent' => 'required|numeric|min:0|max:100',
        ]);

        $setting = SalesIncentiveSetting::current();
        $setting->update([
            'cash_transfer_percent' => $validated['cash_transfer_percent'],
            'credit_giro_percent' => $validated['credit_giro_percent'],
            'office_cash_transfer_percent' => $validated['office_cash_transfer_percent'],
            'office_credit_giro_percent' => $validated['office_credit_giro_percent'],
            'updated_by' => $request->user()->id,
        ]);

        return redirect()->route('sales_incentive.settings')
            ->with('success', 'Persentase insentif Penjualan Sales dan Penjualan Kantor berhasil diperbarui. Persentase baru berlaku untuk nota baru atau nota yang diedit.');
    }

    public function recap(Request $request)
    {
        $filters = $request->validate([
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date|after_or_equal:from_date',
            'sales_id' => 'nullable|integer|exists:karyawans,id',
            'sale_channel' => ['nullable', Rule::in([
                SalesIncentiveEarning::CHANNEL_SALES,
                SalesIncentiveEarning::CHANNEL_OFFICE,
            ])],
            'earning_type' => ['nullable', Rule::in([
                SalesIncentiveEarning::TYPE_IMMEDIATE,
                SalesIncentiveEarning::TYPE_INSTALLMENT,
            ])],
            'per_page' => 'nullable|integer|in:10,25,50,100',
        ]);
        $filters['from_date'] ??= now()->startOfMonth()->toDateString();
        $filters['to_date'] ??= now()->toDateString();
        $filters['per_page'] = (int) ($filters['per_page'] ?? 25);

        $query = SalesIncentiveEarning::query()
            ->whereBetween('earned_at', [
                $filters['from_date'].' 00:00:00',
                $filters['to_date'].' 23:59:59',
            ])
            ->when($filters['sales_id'] ?? null, fn ($query, $id) => $query->where('sales_id', $id))
            ->when($filters['sale_channel'] ?? null, fn ($query, $channel) => $query->where('sale_channel', $channel))
            ->when($filters['earning_type'] ?? null, fn ($query, $type) => $query->where('earning_type', $type));

        $totalBase = (int) (clone $query)->sum('base_amount');
        $totalIncentive = (int) (clone $query)->sum('incentive_amount');
        $summaryRows = (clone $query)
            ->selectRaw('sale_channel, sales_id, sales_name, COUNT(*) as earning_count, SUM(base_amount) as total_base, SUM(incentive_amount) as total_incentive')
            ->groupBy('sale_channel', 'sales_id', 'sales_name')
            ->orderBy('sale_channel')
            ->orderBy('sales_name')
            ->get();
        $earnings = $query->with(['sale', 'officeSale', 'pelunasan'])
            ->orderByDesc('earned_at')
            ->orderByDesc('id')
            ->paginate($filters['per_page'])
            ->withQueryString();
        $salesPeople = Karyawan::whereHas('statusKaryawan', function ($query) {
            $query->whereRaw('LOWER(nama_status_karyawan) LIKE ?', ['%sales%']);
        })->orderBy('nama_karyawan')->get(['id', 'nama_karyawan']);

        return view('sales-incentive.recap', compact(
            'earnings',
            'summaryRows',
            'salesPeople',
            'filters',
            'totalBase',
            'totalIncentive'
        ));
    }
}
