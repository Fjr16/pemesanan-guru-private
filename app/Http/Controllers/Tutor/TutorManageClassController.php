<?php

namespace App\Http\Controllers\Tutor;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\PresensiTutor;
use App\Models\ScheduleLock;
use App\Services\OrderCompletionService;
use App\Services\PresensiTutorService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class TutorManageClassController extends Controller
{
    public function index()
    {
        $tutor = Auth::user()->tutor;

        if (! $tutor) {
            return view('pages.tutor.manage-class', [
                'orders' => [],
            ]);
        }

        $orders = Order::where('tutor_id', $tutor->id)
            ->whereIn('status', ['confirmed', 'complete'])
            ->whereHas('payments', function($item){
                return $item->where('status', 'paid');
            })
            ->with(['student.user', 'orderDetails'])
            ->latest()
            ->get();

        return view('pages.tutor.manage-class', compact('orders'));
    }

    public function show($id)
    {
        $tutor = Auth::user()->tutor;

        abort_unless($tutor, 404);

        $order = Order::where('tutor_id', $tutor->id)
            ->where('id', $id)
            ->whereHas('payments', fn ($query) => $query->where('status', 'paid'))
            ->with(['student.user', 'payments', 'orderDetails.tutorSchedule', 'orderDetails.presensiTutor'])
            ->firstOrFail();

        return view('pages.tutor.manage-class-show', compact('order'));
    }

    public function selesai(
        Request $request,
        $id,
        PresensiTutorService $presensiService,
        OrderCompletionService $completionService
    )
    {
        $tutor = Auth::user()->tutor;
        abort_unless($tutor, 404);

        $data = $request->validate([
            'tujuan_pembelajaran' => ['required', 'string', 'max:500'],
            'materi' => ['required', 'string', 'max:255'],
            'penilaian' => ['required', 'string', 'max:500'],
            'kehadiran' => ['required', 'in:hadir'],
        ]);

        $item = OrderDetail::query()
            ->whereKey($id)
            ->whereHas('order', function ($query) use ($tutor) {
                $query->where('tutor_id', $tutor->id)
                    ->where('status', 'confirmed')
                    ->whereHas('payments', fn ($payment) => $payment->where('status', 'paid'));
            })
            ->with(['order.student', 'presensiTutor'])
            ->firstOrFail();

        if (now('Asia/Jakarta')->lt($item->selesai_at)) {
            return back()->with('error', 'Sesi belum selesai.');
        }

        if (! $item->presensiTutor?->checkout_at) {
            return back()->with('error', 'Lakukan check-in dan check-out sebelum mengirim laporan.');
        }

        if ($item->status === 'completed') {
            return back()->with('error', 'Laporan untuk sesi ini sudah dikirim.');
        }

        DB::transaction(function () use ($item, $data, $presensiService, $completionService) {
            $lockedItem = OrderDetail::query()->lockForUpdate()->findOrFail($item->id);
            $attendance = PresensiTutor::query()
                ->where('order_detail_id', $lockedItem->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedItem->status === 'completed') {
                abort(409, 'Laporan untuk sesi ini sudah dikirim.');
            }

            if (! $attendance->checkin_at || ! $attendance->checkout_at) {
                abort(409, 'Data check-in dan check-out tidak lengkap.');
            }

            $durasiMulai = $attendance->checkin_at->greaterThan($lockedItem->mulai_at)
                ? $attendance->checkin_at
                : $lockedItem->mulai_at;
            $durasiMenit = max(0, intdiv(
                $attendance->checkout_at->getTimestamp() - $durasiMulai->getTimestamp(),
                60
            ));
            $statusPresensi = $attendance->student_confirm === 'no'
                ? 'anomaly'
                : (
                    $presensiService->durasiMemenuhiSyarat($lockedItem, $durasiMenit)
                    && is_string($attendance->foto_hash)
                    && $presensiService->fotoBelumPernahDipakai($attendance->foto_hash, $attendance->id)
                        ? 'valid'
                        : 'review'
                );

            $attendance->update([
                'durasi_menit' => $durasiMenit,
                'status' => $statusPresensi,
            ]);

            $lockedItem->update([
                'tujuan_pembelajaran' => $data['tujuan_pembelajaran'],
                'materi' => $data['materi'],
                'penilaian' => $data['penilaian'],
                'kehadiran' => $data['kehadiran'],
                'status' => 'completed',
            ]);

            ScheduleLock::where('order_detail_id', $lockedItem->id)
                ->where('status', 'locked')
                ->update(['status' => 'confirmed', 'expired_at' => null]);

            $completionService->completeIfAllSessionsDone($lockedItem->order);
        });

        return back()->with('success', 'Laporan sesi berhasil dikirim.');
    }
}
