<?php

namespace App\Services;

use App\Models\Order;

class OrderCompletionService
{
    public function completeIfAllSessionsDone(Order $order): bool
    {
        $lockedOrder = Order::query()
            ->lockForUpdate()
            ->findOrFail($order->id);

        if (
            ! $lockedOrder->orderDetails()->exists()
            || $lockedOrder->orderDetails()->where('status', '!=', 'completed')->exists()
        ) {
            return false;
        }

        $lockedOrder->update(['status' => 'complete']);
        $student = $lockedOrder->student()->firstOrFail();
        $student->tutorRatings()->firstOrCreate([
            'tutor_id' => $lockedOrder->tutor_id,
            'order_id' => $lockedOrder->id,
        ], [
            'status' => 'pending',
            'expired_at' => now()->addDays(7),
            'is_appear' => false,
        ]);

        return true;
    }
}
