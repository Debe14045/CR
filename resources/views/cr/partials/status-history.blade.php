{{-- Riwayat perubahan status CR (jejak audit). Catatan internal tidak ditampilkan ke klien. --}}
@php
    $statusHistories = $changeRequest->statusHistories()->get();
    $showHistoryNotes = !auth()->user()?->isClient();
@endphp
<div style="background: #FFFFFF; border: 1px solid #E2E8F0; border-radius: 12px; padding: 20px 22px; margin-top: 18px;">
    <div style="font-weight: 800; font-size: 0.88rem; margin-bottom: 12px; color: #0F172A;">Riwayat Status CR</div>
    @if($statusHistories->isEmpty())
        <div class="text-muted" style="font-size: 0.8rem;">Belum ada perubahan status yang tercatat.</div>
    @else
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0" style="font-size: 0.8rem;">
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Dari</th>
                        <th>Menjadi</th>
                        <th>Oleh</th>
                        @if($showHistoryNotes)<th>Catatan</th>@endif
                    </tr>
                </thead>
                <tbody>
                    @foreach($statusHistories as $history)
                        <tr>
                            <td class="text-nowrap">{{ $history->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</td>
                            <td>{{ $history::label($history->from_status) }}</td>
                            <td class="fw-bold">{{ $history::label($history->to_status) }}</td>
                            <td>{{ $history->user_name }}@if($history->user_role) <span class="text-muted">({{ strtoupper($history->user_role) }})</span>@endif</td>
                            @if($showHistoryNotes)<td style="overflow-wrap: anywhere;">{{ $history->note ?: '-' }}</td>@endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
