@props(['balance' => null])

@php
    $payments = collect($balance?->pelunasans ?? [])
        ->filter(fn ($payment) => $payment->status === \App\Models\Pelunasan::STATUS_POSTED
            && in_array($payment->metode, [\App\Models\Pelunasan::METHOD_PAYMENT, 'pembayaran'], true))
        ->map(fn ($payment) => [
            'date' => $payment->tanggal_pelunasan,
            'method' => ucfirst((string) $payment->metode_pembayaran),
            'amount' => (int) $payment->total_bayar,
            'note' => $payment->keterangan,
        ]);

    $giroPayments = collect($balance?->giroHolds ?? [])
        ->filter(fn ($hold) => $hold->origin_type === 'original')
        ->flatMap(fn ($hold) => $hold->payments)
        ->map(fn ($payment) => [
            'date' => $payment->tanggal_pelunasan,
            'method' => 'Giro Cair',
            'amount' => (int) $payment->amount,
            'note' => $payment->keterangan,
        ]);

    $payments = $payments->concat($giroPayments)->sortBy('date')->values();
@endphp

@if($payments->isNotEmpty())
    <div class="mt-4">
        <h6 class="fw-semibold">Riwayat Pembayaran</h6>
        <div class="table-responsive">
            <table class="table table-bordered align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Tanggal Bayar</th>
                        <th class="text-end">Jumlah Bayar</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($payments as $payment)
                        <tr>
                            <td>{{ $payment['date']?->format('d/m/Y H:i') ?? '-' }}</td>
                            <td class="text-end">Rp {{ number_format($payment['amount'], 0, ',', '.') }},-</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
