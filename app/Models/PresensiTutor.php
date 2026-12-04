<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PresensiTutor extends Model
{
    protected $fillable = [
        'order_detail_id',
        'checkin_at',
        'checkin_lat',
        'checkin_lng',
        'checkin_foto',
        'checkin_akurasi',
        'foto_hash',
        'jarak_meter',
        'checkout_at',
        'checkout_lat',
        'checkout_lng',
        'checkout_foto',
        'durasi_menit',
        'student_confirm',
        'student_confirm_at',
        'status'
    ];

    protected function casts(): array
    {
        return [
            'checkin_at' => 'datetime',
            'checkout_at' => 'datetime',
            'student_confirm_at' => 'datetime',
            'checkin_lat' => 'float',
            'checkin_lng' => 'float',
            'checkout_lat' => 'float',
            'checkout_lng' => 'float',
            'jarak_meter' => 'integer',
            'durasi_menit' => 'integer',
        ];
    }

    public function orderDetail(): BelongsTo
    {
        return $this->belongsTo(OrderDetail::class);
    }
}
