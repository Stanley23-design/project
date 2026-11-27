@php($canActivate = auth()->user()->isAdmin())
<div class="table-responsive">
    <table class="table table-striped align-middle mb-2">
        <thead class="table-dark">
            <tr>
                <th scope="col">{{ $nameHeading }}</th>
                @if($canActivate)<th scope="col" class="text-end">Aksi</th>@endif
            </tr>
        </thead>
        <tbody>
            @forelse($records as $record)
                <tr>
                    <td>{{ $record->{$nameColumn} }}</td>
                    @if($canActivate)
                        <td class="text-end">
                            <form action="{{ route($activationRoute, $record->id) }}" method="POST">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="is_active" value="1">
                                <input type="hidden" name="from_inactive" value="1">
                                <button type="submit" class="btn btn-sm btn-outline-success text-nowrap">Aktifkan Kembali</button>
                            </form>
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $canActivate ? 2 : 1 }}" class="text-center text-muted py-4">Belum ada data nonaktif.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
{{ $records->links('pagination::simple-bootstrap-5') }}
