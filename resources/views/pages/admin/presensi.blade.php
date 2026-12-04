@extends('layouts.admin')

@section('title', 'Tinjau Presensi — Admin TutorKu')
@section('page-title', 'Tinjau Presensi')

@section('content')
    @forelse($presensi as $attendance)
        @php
            $detail = $attendance->orderDetail;
            $order = $detail->order;
        @endphp
        <article class="card border-0 shadow-sm mb-3">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
                    <div>
                        <h2 class="h6 mb-1">Pesanan #{{ $order->id }} · Sesi #{{ $detail->id }}</h2>
                        <div class="small text-muted">
                            {{ $detail->tanggal->translatedFormat('l, d F Y') }} · {{ $detail->jam_start }}–{{ $detail->jam_end }} WIB
                        </div>
                    </div>
                    <div>
                        <span class="badge text-bg-{{ $attendance->status === 'anomaly' ? 'danger' : 'warning' }}">
                            {{ ucfirst($attendance->status) }}
                        </span>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="small text-muted">Tutor · Siswa</div>
                        <div>{{ $order->tutor->name ?? '-' }} · {{ $order->student->name ?? '-' }}</div>
                        <div class="small text-muted mt-2">
                            Check-in {{ $attendance->checkin_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') ?? '-' }}
                            · Check-out {{ $attendance->checkout_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') ?? '-' }}
                        </div>
                        <div class="small text-muted">
                            Jarak {{ $attendance->jarak_meter ?? '-' }} m · Durasi {{ $attendance->durasi_menit ?? '-' }} menit
                            · Konfirmasi siswa: {{ $attendance->student_confirm }}
                        </div>
                        @if($detail->materi)
                            <div class="small mt-2">Materi laporan: {{ $detail->materi }}</div>
                        @endif
                    </div>
                    <div class="col-md-6">
                        <div class="d-flex flex-wrap gap-2">
                            @foreach([
                                'Check-in' => $attendance->checkin_foto,
                                'Check-out' => $attendance->checkout_foto,
                            ] as $label => $path)
                                @if($path)
                                    <a href="{{ \Illuminate\Support\Facades\Storage::url($path) }}" target="_blank" rel="noopener">
                                        <img src="{{ \Illuminate\Support\Facades\Storage::url($path) }}" alt="Foto {{ $label }}" style="width:120px;height:90px;object-fit:cover;border-radius:8px;">
                                        <span class="small d-block">{{ $label }}</span>
                                    </a>
                                @endif
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="d-flex gap-2 mt-3">
                    <form method="POST" action="{{ route('admin.presensi.putuskan', $attendance) }}">
                        @csrf
                        <button class="btn btn-success btn-sm" type="submit" name="status" value="valid">Sahkan</button>
                    </form>
                    <form method="POST" action="{{ route('admin.presensi.putuskan', $attendance) }}">
                        @csrf
                        <button class="btn btn-outline-danger btn-sm" type="submit" name="status" value="rejected">Tolak presensi</button>
                    </form>
                </div>
            </div>
        </article>
    @empty
        <div class="alert alert-light border">Tidak ada presensi yang perlu ditinjau.</div>
    @endforelse

    {{ $presensi->links() }}
@endsection
