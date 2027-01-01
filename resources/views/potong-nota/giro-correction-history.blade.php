<x-app-layout>
    <div class="container py-5">
        <h2 class="text-primary mb-4">Riwayat Pencairan Giro</h2>
        <p>{{ $hold->financialBalance?->source_code }} &middot; {{ $hold->no_giro }}</p>
        @if($hold->pelunasan && $hold->payments->isEmpty())
            <p><a class="btn btn-outline-primary" href="{{ route('pelunasan.correction.edit', ['pelunasan', $hold->pelunasan->id]) }}">Edit Pembayaran Giro</a></p>
        @endif
        <table class="table table-bordered"><thead><tr><th>Tanggal</th><th>Jumlah</th><th>Keterangan</th><th>Aksi</th></tr></thead><tbody>
            @forelse($hold->payments as $payment)
                <tr><td>{{ $payment->tanggal_pelunasan?->format('d/m/Y H:i') }}</td><td>Rp {{ number_format($payment->amount, 0, ',', '.') }}</td>
                    <td>{{ $payment->keterangan }}</td><td><a class="btn btn-sm btn-outline-primary" href="{{ route('pelunasan.correction.edit', ['giro_clearing', $payment->id]) }}">Edit</a></td></tr>
            @empty<tr><td colspan="4">Belum ada pencairan.</td></tr>@endforelse
        </tbody></table>
    </div>
</x-app-layout>
