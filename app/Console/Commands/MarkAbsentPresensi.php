<?php

namespace App\Console\Commands;

use App\Models\OrderDetail;
use App\Models\Order;
use App\Models\PresensiTutor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Services\OrderCompletionService;

class MarkAbsentPresensi extends Command
{
    protected $signature = 'presensi:mark-absent';

    protected $description = 'Tandai sesi berbayar yang telah lewat tanpa check-in sebagai absent';

    public function handle(OrderCompletionService $completionService): int
    {
        $now = now('Asia/Jakarta');

        OrderDetail::query()
            ->whereHas('order', function ($query) {
                $query->where('status', 'confirmed')
                    ->whereHas('payments', fn ($payment) => $payment->where('status', 'paid'));
            })
            ->where(function ($query) use ($now) {
                $query->whereDate('tanggal', '<', $now->toDateString())
                    ->orWhere(function ($today) use ($now) {
                        $today->whereDate('tanggal', $now->toDateString())
                            ->whereTime('jam_end', '<=', $now->format('H:i:s'));
                    });
            })
            ->where(function ($query) {
                $query->whereDoesntHave('presensiTutor')
                    ->orWhereHas('presensiTutor', fn ($presensi) => $presensi->where('status', 'absent'));
            })
            ->chunkById(100, function ($sessions) use ($completionService) {
                foreach ($sessions as $session) {
                    DB::transaction(function () use ($session, $completionService) {
                        $lockedSession = OrderDetail::query()
                            ->lockForUpdate()
                            ->findOrFail($session->id);
                        $now = now('Asia/Jakarta');
                        $checkinDeadline = $lockedSession->mulai_at
                            ->copy()
                            ->addMinutes((int) config('presensi.checkin_sesudah'));

                        if ($now->lt($lockedSession->selesai_at) || $now->lt($checkinDeadline)) {
                            return;
                        }

                        $order = Order::query()
                            ->whereKey($lockedSession->order_id)
                            ->where('status', 'confirmed')
                            ->whereHas('payments', fn ($payment) => $payment->where('status', 'paid'))
                            ->lockForUpdate()
                            ->first();

                        if (! $order) {
                            return;
                        }

                        $attendance = PresensiTutor::query()
                            ->where('order_detail_id', $lockedSession->id)
                            ->lockForUpdate()
                            ->first();

                        if ($attendance && $attendance->status !== 'absent') {
                            return;
                        }

                        if (! $attendance) {
                            $lockedSession->presensiTutor()->create([
                                'status' => 'absent',
                                'student_confirm' => 'pending',
                            ]);
                        }

                        if ($lockedSession->status !== 'completed' || $lockedSession->kehadiran !== 'alpha') {
                            $lockedSession->update([
                                'status' => 'completed',
                                'kehadiran' => 'alpha',
                            ]);
                        }

                        $completionService->completeIfAllSessionsDone($order);
                    });
                }
            });

        $this->info('Sesi tanpa check-in telah diperiksa.');

        return self::SUCCESS;
    }
}
