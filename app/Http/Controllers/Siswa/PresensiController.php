<?php

namespace App\Http\Controllers\Siswa;

use App\Http\Controllers\Controller;
use App\Models\OrderDetail;
use App\Models\PresensiTutor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PresensiController extends Controller
{
    public function konfirmasi(Request $request, OrderDetail $orderDetail): RedirectResponse
    {
        $student = Auth::user()->student;
        abort_unless($student, 404);

        $detail = OrderDetail::query()
            ->whereKey($orderDetail->id)
            ->whereHas('order', fn ($query) => $query->where('student_id', $student->id))
            ->with('order')
            ->firstOrFail();

        $data = $request->validate([
            'konfirmasi' => ['required', 'in:yes,no'],
            'status' => ['nullable', 'in:all,menunggu,selesai'],
            'tutor' => ['nullable', 'string', 'max:100'],
            'tanggal_mulai' => ['nullable', 'date_format:Y-m-d'],
            'tanggal_selesai' => ['nullable', 'date_format:Y-m-d'],
        ]);

        DB::transaction(function () use ($detail, $data) {
            $lockedDetail = OrderDetail::query()->lockForUpdate()->findOrFail($detail->id);
            if ($lockedDetail->status !== 'completed') {
                throw ValidationException::withMessages([
                    'konfirmasi' => 'Konfirmasi tersedia setelah laporan sesi dikirim.',
                ]);
            }

            $presensi = PresensiTutor::query()
                ->where('order_detail_id', $detail->id)
                ->lockForUpdate()
                ->first();

            if (
                ! $presensi
                || ! $presensi->checkout_at
                || $presensi->student_confirm !== 'pending'
                || in_array($presensi->status, ['rejected', 'absent'], true)
            ) {
                throw ValidationException::withMessages([
                    'konfirmasi' => 'Presensi ini belum dapat dikonfirmasi.',
                ]);
            }

            $presensi->update([
                'student_confirm' => $data['konfirmasi'],
                'student_confirm_at' => now('Asia/Jakarta'),
                'status' => $data['konfirmasi'] === 'no' ? 'anomaly' : $presensi->status,
            ]);
        });

        $filters = array_intersect_key($data, array_flip([
            'status',
            'tutor',
            'tanggal_mulai',
            'tanggal_selesai',
        ]));

        return redirect()
            ->route('siswa.rekap-kelas', array_filter($filters, fn ($value) => $value !== null && $value !== ''))
            ->with('success', 'Konfirmasi presensi berhasil disimpan.');
    }
}
