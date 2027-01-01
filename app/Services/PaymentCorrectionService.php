<?php

namespace App\Services;

use App\FinancialBalanceService;
use App\GiroHoldService;
use App\Models\FinancialBalance;
use App\Models\GiroHold;
use App\Models\GiroHoldPayment;
use App\Models\Pelunasan;
use App\Models\User;
use App\SalesIncentiveService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Atomic correction of an existing credit settlement. Not exposed as a route. */
final class PaymentCorrectionService
{
    public function correctGiroClearing(int $id, array $values, User $actor): GiroHoldPayment
    {
        return DB::transaction(function () use ($id, $values, $actor) {
            $reference = GiroHoldPayment::with('giroHold')->findOrFail($id);
            $referenceHold = $reference->giroHold;
            if (!$referenceHold) {
                throw ValidationException::withMessages(['payment' => 'Hold Giro tidak ditemukan.']);
            }
            app(PaymentCorrectionDayGuard::class)->check(
                $reference->getRawOriginal('created_at'), $reference->getRawOriginal('tanggal_pelunasan'),
                $values['tanggal_pelunasan'], true
            );
            $balance = FinancialBalance::query()->lockForUpdate()->findOrFail($referenceHold->financial_balance_id);
            $hold = GiroHold::query()->lockForUpdate()->findOrFail($referenceHold->id);
            $payment = GiroHoldPayment::query()->lockForUpdate()->findOrFail($id);
            if ((int) $payment->giro_hold_id !== (int) $hold->id || (int) $hold->financial_balance_id !== (int) $balance->id) {
                throw ValidationException::withMessages(['payment' => 'Data Giro berubah. Muat ulang dan coba lagi.']);
            }
            if ($payment->getRawOriginal('created_at') !== $reference->getRawOriginal('created_at')
                || $payment->getRawOriginal('tanggal_pelunasan') !== $reference->getRawOriginal('tanggal_pelunasan')
                || $payment->getRawOriginal('updated_at') !== $reference->getRawOriginal('updated_at')
                || $payment->getRawOriginal('amount') !== $reference->getRawOriginal('amount')
                || $payment->getRawOriginal('keterangan') !== $reference->getRawOriginal('keterangan')) {
                throw ValidationException::withMessages(['payment' => 'Pembayaran berubah. Muat ulang dan coba lagi.']);
            }
            if (!in_array($hold->origin_type, ['original', 'pelunasan'], true)) {
                throw ValidationException::withMessages(['payment' => 'Asal Giro tidak dikenali.']);
            }
            if ($hold->payments()->where('id', '>', $payment->id)->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['payment' => 'Pencairan berikutnya sudah ada pada Giro ini.']);
            }
            $newAmount = (int) ($values['total_bayar'] ?? 0);
            $otherPaid = (int) $hold->payments()->where('id', '<>', $payment->id)->lockForUpdate()->get()->sum('amount');
            if ($newAmount < 0 || $otherPaid + $newAmount > (int) $hold->amount) {
                throw ValidationException::withMessages(['total_bayar' => 'Total cair tidak boleh negatif atau melebihi nilai Giro.']);
            }
            if ($hold->origin_type === 'original' && $balance->pelunasans()->where('created_at', '>=', $payment->created_at)->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['payment' => 'Pembayaran berikutnya sudah ada pada nota ini.']);
            }
            $before = ['payment' => $payment->getAttributes(), 'balance' => $balance->getAttributes(), 'giro' => $hold->getAttributes()];
            $updated = $hold->origin_type === 'original'
                ? app(FinancialBalanceService::class)->correctPaymentAmount($balance, (int) $payment->amount, $newAmount)
                : $balance;
            $payment->amount = $newAmount;
            $payment->tanggal_pelunasan = CarbonImmutable::parse($values['tanggal_pelunasan'], config('closing.timezone', 'Asia/Makassar'))->format('Y-m-d H:i:s');
            $payment->keterangan = $values['keterangan'] ?? null;
            $payment->save();
            app(PaymentCorrectionAudit::class)->record('giro_clearing', $payment->id, $balance->id, $actor, $before,
                ['payment' => $payment->fresh()->getAttributes(), 'balance' => $updated->getAttributes(), 'giro' => $hold->getAttributes()]);
            return $payment;
        }, 3);
    }

    public function correctSettlement(int $id, array $values, User $actor): Pelunasan
    {
        return DB::transaction(function () use ($id, $values, $actor) {
            $reference = Pelunasan::findOrFail($id);
            app(PaymentCorrectionDayGuard::class)->check(
                $reference->getRawOriginal('created_at'), $reference->getRawOriginal('tanggal_pelunasan'),
                $values['tanggal_pelunasan'], false
            );
            $balance = FinancialBalance::query()->lockForUpdate()->findOrFail($reference->financial_balance_id);
            $payment = Pelunasan::query()->lockForUpdate()->findOrFail($id);
            if ($payment->getRawOriginal('created_at') !== $reference->getRawOriginal('created_at')
                || $payment->getRawOriginal('tanggal_pelunasan') !== $reference->getRawOriginal('tanggal_pelunasan')
                || $payment->getRawOriginal('updated_at') !== $reference->getRawOriginal('updated_at')
                || $payment->getRawOriginal('total_bayar') !== $reference->getRawOriginal('total_bayar')
                || $payment->getRawOriginal('metode_pembayaran') !== $reference->getRawOriginal('metode_pembayaran')
                || $payment->getRawOriginal('keterangan') !== $reference->getRawOriginal('keterangan')) {
                throw ValidationException::withMessages(['payment' => 'Pembayaran berubah. Muat ulang dan coba lagi.']);
            }
            if ($payment->metode !== Pelunasan::METHOD_PAYMENT || $payment->status !== Pelunasan::STATUS_POSTED
                || $payment->potong_nota_id !== null || (int) $payment->financial_balance_id !== (int) $balance->id) {
                throw ValidationException::withMessages(['payment' => 'Pembayaran ini tidak dapat diubah.']);
            }
            if (Pelunasan::where('financial_balance_id', $balance->id)->where('id', '>', $payment->id)->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['payment' => 'Pembayaran berikutnya sudah ada pada nota ini.']);
            }
            $method = $values['metode_pembayaran'] ?? '';
            $amount = (int) ($values['total_bayar'] ?? 0);
            if (!in_array($method, ['cash', 'transfer', 'giro'], true) || $amount < 0) {
                throw ValidationException::withMessages(['payment' => 'Metode atau total pembayaran tidak valid.']);
            }
            $hold = GiroHold::query()->where('pelunasan_id', $payment->id)->lockForUpdate()->first();
            if ($hold && $hold->payments()->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['payment' => 'Giro sudah memiliki pencairan dan tidak dapat diubah.']);
            }
            if ($payment->metode_pembayaran === 'giro' && (int) $payment->total_bayar > 0 && !$hold) {
                throw ValidationException::withMessages(['payment' => 'Data Hold Giro tidak ditemukan.']);
            }
            if ($amount > 0 && $method === 'giro' && (empty(trim((string) ($values['no_giro'] ?? ''))) || empty($values['hari_cair_giro']))) {
                throw ValidationException::withMessages(['no_giro' => 'Nomor dan tanggal cair Giro wajib diisi.']);
            }
            if ($amount > 0 && $method === 'giro' && (!CarbonImmutable::hasFormat($values['hari_cair_giro'], 'Y-m-d')
                || $values['hari_cair_giro'] < CarbonImmutable::parse($values['tanggal_pelunasan'])->toDateString())) {
                throw ValidationException::withMessages(['hari_cair_giro' => 'Tanggal cair Giro tidak valid atau sebelum tanggal pelunasan.']);
            }
            $before = ['payment' => $payment->getAttributes(), 'balance' => $balance->getAttributes(), 'giro' => $hold?->getAttributes()];
            $updated = app(FinancialBalanceService::class)->correctPaymentAmount($balance, (int) $payment->total_bayar, $amount);
            $payment->total_bayar = $amount;
            $payment->saldo_sesudah = $updated->remaining_amount;
            $payment->pelunasan_penuh = $updated->remaining_amount === 0;
            $payment->metode_pembayaran = $method;
            $payment->tanggal_pelunasan = CarbonImmutable::parse($values['tanggal_pelunasan'], config('closing.timezone', 'Asia/Makassar'))
                ->setTimezone(config('app.timezone', 'UTC'));
            $payment->keterangan = $values['keterangan'] ?? null;
            $payment->save();
            if ($hold && ($method !== 'giro' || $amount === 0)) {
                $hold->delete();
            }
            $newHold = null;
            if ($method === 'giro' && $amount > 0) {
                if ($hold) {
                    $hold->update(['no_giro' => trim($values['no_giro']), 'amount' => $amount,
                        'issued_at' => $payment->tanggal_pelunasan, 'clearing_date' => $values['hari_cair_giro']]);
                    $newHold = $hold->fresh();
                } else {
                    $newHold = app(GiroHoldService::class)->recordSettlement($payment, trim($values['no_giro']), $values['hari_cair_giro']);
                }
            }
            app(SalesIncentiveService::class)->recordPelunasan($payment->fresh());
            app(PaymentCorrectionAudit::class)->record('pelunasan', $payment->id, $balance->id, $actor, $before,
                ['payment' => $payment->fresh()->getAttributes(), 'balance' => $updated->getAttributes(), 'giro' => $newHold?->getAttributes()]);
            return $payment;
        }, 3);
    }
}
