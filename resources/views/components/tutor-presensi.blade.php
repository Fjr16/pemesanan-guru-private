@php
    $attendance = $detail->presensiTutor;
    $canAttend = $order->status === 'confirmed' && $order->payments->contains('status', 'paid');
@endphp

<section class="tk-presensi-card" aria-label="Presensi tutor">
    <div class="tk-presensi-heading">
        <strong>Presensi tutor</strong>
        @if($attendance)
            <span class="badge text-bg-{{ match($attendance->status) {
                'valid' => 'success',
                'review', 'anomaly' => 'warning',
                'rejected', 'absent' => 'danger',
                default => 'primary',
            } }}">{{ ucfirst($attendance->status) }}</span>
        @else
            <span class="badge text-bg-secondary">Belum check-in</span>
        @endif
    </div>

    <div class="alert alert-info py-2 px-3 small mb-3">
        <strong>Aturan presensi:</strong>
        check-in {{ config('presensi.checkin_sebelum') }} menit sebelum hingga
        {{ config('presensi.checkin_sesudah') }} menit setelah jadwal mulai;
        lokasi check-in dan check-out maksimal {{ config('presensi.radius_meter') }} m
        dari titik kelas dengan akurasi GPS maksimal {{ config('presensi.akurasi_maks') }} m.
        Unggah foto JPG/PNG/WEBP maksimal 2 MB dan gunakan foto berbeda untuk check-in
        dan check-out. Durasi kelas yang tercatat minimal
        {{ (int) round(config('presensi.durasi_min_persen') * 100) }}% dari jadwal.
    </div>

    @if(! $attendance && $canAttend)
        @include('components.tutor-presensi-action', [
            'detail' => $detail,
            'action' => route('tutor.kelas.presensi.checkin', $detail->id),
            'label' => 'Check-in',
            'photoLabel' => 'Foto check-in',
        ])
    @elseif($attendance && ! $attendance->checkout_at && $attendance->status === 'pending' && $canAttend)
        @include('components.tutor-presensi-action', [
            'detail' => $detail,
            'action' => route('tutor.kelas.presensi.checkout', $detail->id),
            'label' => 'Check-out',
            'photoLabel' => 'Foto check-out',
        ])
        <p class="tk-presensi-meta mb-0">
            Check-in: {{ $attendance->checkin_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
        </p>
    @elseif($attendance)
        <p class="tk-presensi-meta mb-0">
            @if($attendance->checkin_at)
                Check-in {{ $attendance->checkin_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
            @endif
            @if($attendance->checkout_at)
                · Check-out {{ $attendance->checkout_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
            @endif
            @if($attendance->status === 'absent')
                Tidak ada check-in sampai jadwal berakhir.
            @endif
        </p>
    @elseif(! $attendance && ! $canAttend)
        <p class="tk-presensi-meta mb-0">Presensi hanya tersedia untuk pesanan terkonfirmasi dan sudah dibayar.</p>
    @else
        <p class="tk-presensi-meta mb-0">Check-in tersedia untuk pesanan terkonfirmasi dan sudah dibayar.</p>
    @endif
</section>

@once
    @push('styles')
        <style>
            .tk-presensi-card{background:#f8f9fc;border:1px solid #e8eaf0;border-radius:10px;padding:14px 16px;margin:12px 0}
            .tk-presensi-heading{display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;color:#1a1a2e;font-size:13px}
            .tk-presensi-meta{font-size:12px;color:#75809a;margin-top:8px}
            .tk-presensi-error{font-size:12px;color:#dc2626;margin-top:8px}
        </style>
    @endpush
    @push('scripts')
        <script>
            $(document).on('submit', '.tk-presensi-form', function (event) {
                event.preventDefault();
                const form = this;
                const button = form.querySelector('button[type="submit"]');
                const error = form.querySelector('.tk-presensi-error');

                if (!navigator.geolocation) {
                    error.textContent = 'Perangkat tidak mendukung akses lokasi.';
                    return;
                }

                button.disabled = true;
                error.textContent = 'Mengambil lokasi...';
                navigator.geolocation.getCurrentPosition(function (position) {
                    form.querySelector('[name="latitude"]').value = position.coords.latitude;
                    form.querySelector('[name="longitude"]').value = position.coords.longitude;
                    form.querySelector('[name="akurasi"]').value = position.coords.accuracy;
                    error.textContent = 'Mengirim presensi...';

                    $.ajax({
                        url: form.action,
                        method: 'POST',
                        data: new FormData(form),
                        processData: false,
                        contentType: false,
                        headers: { Accept: 'application/json' }
                    }).done(function () {
                        window.location.reload();
                    }).fail(function (response) {
                        const errors = response.responseJSON?.errors;
                        error.textContent = errors
                            ? Object.values(errors).flat().join(' ')
                            : (response.responseJSON?.message || 'Presensi gagal disimpan.');
                        button.disabled = false;
                    });
                }, function () {
                    error.textContent = 'Lokasi tidak dapat diakses. Izinkan akses lokasi lalu coba lagi.';
                    button.disabled = false;
                }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
            });
        </script>
    @endpush
@endonce
