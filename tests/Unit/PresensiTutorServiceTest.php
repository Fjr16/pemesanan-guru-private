<?php

namespace Tests\Unit;

use App\Models\OrderDetail;
use App\Services\PresensiTutorService;
use Tests\TestCase;

class PresensiTutorServiceTest extends TestCase
{
    public function test_it_detects_when_checkin_and_checkout_use_the_same_photo(): void
    {
        $service = new PresensiTutorService();
        $photoHash = hash('sha256', 'same-photo');

        $this->assertTrue($service->fotoSama($photoHash, $photoHash));
        $this->assertFalse($service->fotoSama($photoHash, hash('sha256', 'different-photo')));
    }

    public function test_it_calculates_distance_between_coordinates_in_meters(): void
    {
        $service = new PresensiTutorService();

        $this->assertSame(0.0, $service->jarakMeter(-6.2, 106.8, -6.2, 106.8));
        $this->assertGreaterThan(110000, $service->jarakMeter(0, 0, 0, 1));
    }

    public function test_it_checks_configured_minimum_attendance_duration(): void
    {
        config(['presensi.durasi_min_persen' => 0.7]);
        $detail = new OrderDetail([
            'tanggal' => '2026-12-05',
            'jam_start' => '10:00:00',
            'jam_end' => '11:01:00',
        ]);
        $service = new PresensiTutorService();

        $this->assertFalse($service->durasiMemenuhiSyarat($detail, 42));
        $this->assertTrue($service->durasiMemenuhiSyarat($detail, 43));
    }
}
