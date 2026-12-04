<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(
    [
        'order_id', 
        'tutor_schedule_id', 
        'tanggal', 
        'jam_start', 
        'jam_end', 
        'harga',
        'tujuan_pembelajaran',
        'materi',
        'penilaian',
        'kehadiran',
        'status'
    ]
)]

class OrderDetail extends Model
{
    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
        ];
    }

    public function order(){
        return $this->belongsTo(Order::class);
    }
    public function tutorSchedule(){
        return $this->belongsTo(TutorSchedule::class);
    }
    public function scheduleLock(){
        return $this->hasOne(ScheduleLock::class)
        ->where('status', 'locked')
        ->orWhere('status', 'confirmed');
    }

    public function presensiTutor(): HasOne
    {
        return $this->hasOne(PresensiTutor::class);
    }

    public function getMulaiAtAttribute(): Carbon
    {
        return Carbon::parse($this->tanggal->format('Y-m-d').' '.$this->jam_start, 'Asia/Jakarta');
    }

    public function getSelesaiAtAttribute(): Carbon
    {
        return Carbon::parse($this->tanggal->format('Y-m-d').' '.$this->jam_end, 'Asia/Jakarta');
    }

    public function durasiMenit(): int
    {
        return (int) $this->mulai_at->diffInMinutes($this->selesai_at);
    }
}
