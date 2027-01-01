<?php

namespace App\Http\Controllers;

use App\Models\GiroHold;
use App\Models\GiroHoldPayment;
use App\Models\Pelunasan;
use App\Services\PaymentCorrectionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class PaymentCorrectionController extends Controller
{
    private function authorizePayment(Request $request, string $type, $payment): void
    {
        abort_unless(config('features.payment_correction', false), 404);
        $account = $type === 'giro_clearing' ? $payment->giroHold?->account_type : $payment->account_type;
        abort_unless(in_array($account, ['piutang', 'utang'], true), 404);
        $user = $request->user();
        $allowed = $type === 'giro_clearing'
            ? $user?->canAccessPage('pelunasan_hold_'.$account)
            : ($user?->canAccessPage('pelunasan_'.$account)
                || ($payment->metode_pembayaran === 'giro' && $user?->canAccessPage('pelunasan_hold_'.$account)));
        abort_unless($allowed, 403);
        abort_unless(Schema::hasTable('payment_closing_day_locks') && Schema::hasTable('payment_correction_audits'), 503,
            'Fitur koreksi pembayaran belum dipasang.');
    }

    private function payment(string $type, int $id)
    {
        abort_unless(in_array($type, ['pelunasan', 'giro_clearing'], true), 404);
        return $type === 'pelunasan' ? Pelunasan::with('balance', 'giroHold')->findOrFail($id)
            : GiroHoldPayment::with('giroHold.financialBalance')->findOrFail($id);
    }

    public function edit(Request $request, string $type, int $id)
    {
        $payment = $this->payment($type, $id);
        $this->authorizePayment($request, $type, $payment);
        $maxAmount = $type === 'pelunasan'
            ? max(0, (int) $payment->balance->remaining_amount + (int) $payment->total_bayar)
            : max(0, (int) $payment->giroHold->amount - (int) $payment->giroHold->payments()->where('id', '<>', $payment->id)->sum('amount'));
        $account = $type === 'giro_clearing' ? $payment->giroHold->account_type : $payment->account_type;
        $returnToHold = $type === 'giro_clearing' || !$request->user()->canAccessPage('pelunasan_'.$account);
        $backRoute = $returnToHold ? 'pelunasan.status_hold_'.$account : 'pelunasan.'.$account;
        return view('potong-nota.payment-correction', compact('payment', 'type', 'maxAmount', 'backRoute'));
    }

    public function update(Request $request, string $type, int $id, PaymentCorrectionService $service)
    {
        $payment = $this->payment($type, $id);
        $this->authorizePayment($request, $type, $payment);
        $rules = ['tanggal_pelunasan' => 'required|date', 'total_bayar' => 'required|integer|min:0', 'keterangan' => 'nullable|string|max:1000'];
        if ($type === 'pelunasan') {
            $rules += ['metode_pembayaran' => ['required', Rule::in(['cash', 'transfer', 'giro'])],
                'no_giro' => ['nullable', Rule::requiredIf(fn () => $request->input('metode_pembayaran') === 'giro' && (int) $request->input('total_bayar') > 0), 'string', 'max:100'],
                'hari_cair_giro' => ['nullable', Rule::requiredIf(fn () => $request->input('metode_pembayaran') === 'giro' && (int) $request->input('total_bayar') > 0), 'date_format:Y-m-d']];
        }
        $values = $request->validate($rules);
        if ($type === 'pelunasan') {
            $service->correctSettlement($id, $values, $request->user());
            $balance = $payment->balance;
        } else {
            $service->correctGiroClearing($id, $values, $request->user());
            $balance = $payment->giroHold->financialBalance;
        }
        $returnToHold = $type === 'giro_clearing' || !$request->user()->canAccessPage('pelunasan_'.$balance->account_type);
        $route = $returnToHold ? 'pelunasan.status_hold_'.$balance->account_type : 'pelunasan.'.$balance->account_type;
        return redirect()->route($route)->with('success', 'Koreksi pembayaran berhasil disimpan.');
    }

    public function giroHistory(Request $request, int $id)
    {
        abort_unless(config('features.payment_correction', false), 404);
        $hold = GiroHold::with(['financialBalance', 'payments', 'pelunasan'])->findOrFail($id);
        abort_unless(in_array($hold->account_type, ['piutang', 'utang'], true), 404);
        abort_unless($request->user()?->canAccessPage('pelunasan_hold_'.$hold->account_type), 403);
        abort_unless(Schema::hasTable('payment_closing_day_locks') && Schema::hasTable('payment_correction_audits'), 503);
        return view('potong-nota.giro-correction-history', compact('hold'));
    }
}
