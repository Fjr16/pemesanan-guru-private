<?php

namespace App\Http\Controllers\Tutor;

use App\Http\Controllers\Controller;
use App\Models\OrderDetail;
use App\Models\PresensiTutor;
use App\Services\PresensiTutorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class PresensiTutorController extends Controller
{
    public function checkin(Request $request, OrderDetail $orderDetail): JsonResponse
    {
        $detail = $this->tutorSession($orderDetail);
        $data = $this->locationData($request);
        $now = now('Asia/Jakarta');
        $mulai = $detail->mulai_at;
        $batasAwal = $mulai->copy()->subMinutes((int) config('presensi.checkin_sebelum'));
        $batasAkhir = $mulai->copy()->addMinutes((int) config('presensi.checkin_sesudah'));

        if ($now->lt($batasAwal) || $now->gt($batasAkhir)) {
            throw ValidationException::withMessages([
                'checkin' => 'Check-in hanya dapat dilakukan dalam rentang waktu yang diizinkan.',
            ]);
        }

        $jarak = $this->jarakKeLokasi($detail, $data['latitude'], $data['longitude']);
        $this->validasiJarak($jarak);
        $photo = $data['foto'];
        $hash = hash_file('sha256', $photo->getRealPath());

        if (! is_string($hash)) {
            throw new \RuntimeException('Foto check-in tidak dapat diproses.');
        }

        $presensi = DB::transaction(function () use ($detail, $data, $jarak, $hash, $photo) {
            $lockedDetail = OrderDetail::query()->lockForUpdate()->findOrFail($detail->id);

            if ($lockedDetail->presensiTutor()->exists()) {
                throw ValidationException::withMessages([
                    'checkin' => 'Check-in untuk sesi ini sudah tercatat.',
                ]);
            }

            $path = $photo->storePublicly(
                'presensi/'.$lockedDetail->id.'/checkin',
                'public'
            );

            if (! $path) {
                throw new \RuntimeException('Foto check-in gagal disimpan.');
            }

            try {
                return $lockedDetail->presensiTutor()->create([
                    'checkin_at' => now('Asia/Jakarta'),
                    'checkin_lat' => $data['latitude'],
                    'checkin_lng' => $data['longitude'],
                    'checkin_foto' => $path,
                    'checkin_akurasi' => $data['akurasi'],
                    'foto_hash' => $hash,
                    'jarak_meter' => (int) round($jarak),
                    'student_confirm' => 'pending',
                    'status' => 'pending',
                ]);
            } catch (\Throwable $exception) {
                Storage::disk('public')->delete($path);
                throw $exception;
            }
        });

        return response()->json([
            'message' => 'Check-in berhasil dicatat.',
            'status' => $presensi->status,
        ]);
    }

    public function checkout(
        Request $request,
        OrderDetail $orderDetail,
        PresensiTutorService $presensiService
    ): JsonResponse
    {
        $detail = $this->tutorSession($orderDetail);
        $data = $this->locationData($request);
        $jarak = $this->jarakKeLokasi($detail, $data['latitude'], $data['longitude']);
        $this->validasiJarak($jarak);
        $photo = $data['foto'];
        $checkoutHash = hash_file('sha256', $photo->getRealPath());

        if (! is_string($checkoutHash)) {
            throw new \RuntimeException('Foto check-out tidak dapat diproses.');
        }

        DB::transaction(function () use ($detail, $data, $jarak, $photo, $checkoutHash, $presensiService) {
            $presensi = PresensiTutor::query()
                ->where('order_detail_id', $detail->id)
                ->lockForUpdate()
                ->first();

            if (! $presensi || ! $presensi->checkin_at) {
                throw ValidationException::withMessages([
                    'checkout' => 'Check-in harus dilakukan sebelum check-out.',
                ]);
            }

            if ($presensi->checkout_at) {
                throw ValidationException::withMessages([
                    'checkout' => 'Check-out untuk sesi ini sudah tercatat.',
                ]);
            }

            if (now('Asia/Jakarta')->lt($detail->mulai_at)) {
                throw ValidationException::withMessages([
                    'checkout' => 'Check-out belum dapat dilakukan sebelum sesi dimulai.',
                ]);
            }

            if (
                is_string($presensi->foto_hash)
                && $presensiService->fotoSama($presensi->foto_hash, $checkoutHash)
            ) {
                throw ValidationException::withMessages([
                    'foto' => 'Foto check-out harus berbeda dari foto check-in.',
                ]);
            }

            $path = $photo->storePublicly(
                'presensi/'.$detail->id.'/checkout',
                'public'
            );

            if (! $path) {
                throw new \RuntimeException('Foto check-out gagal disimpan.');
            }

            try {
                $presensi->update([
                    'checkout_at' => now('Asia/Jakarta'),
                    'checkout_lat' => $data['latitude'],
                    'checkout_lng' => $data['longitude'],
                    'checkout_foto' => $path,
                ]);
            } catch (\Throwable $exception) {
                Storage::disk('public')->delete($path);
                throw $exception;
            }
        });

        return response()->json(['message' => 'Check-out berhasil dicatat.']);
    }

    private function tutorSession(OrderDetail $orderDetail): OrderDetail
    {
        $tutor = request()->user()->tutor;
        abort_unless($tutor, 404);

        return OrderDetail::query()
            ->whereKey($orderDetail->id)
            ->whereHas('order', function ($query) use ($tutor) {
                $query->where('tutor_id', $tutor->id)
                    ->where('status', 'confirmed')
                    ->whereHas('payments', fn ($payment) => $payment->where('status', 'paid'));
            })
            ->with('order')
            ->firstOrFail();
    }

    private function locationData(Request $request): array
    {
        return $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'akurasi' => [
                'required',
                'numeric',
                'min:0',
                'max:'.(int) config('presensi.akurasi_maks'),
            ],
            'foto' => [
                'required',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:'.(int) config('presensi.foto_maks_kb'),
            ],
        ], [
            'latitude.required' => 'Latitude lokasi harus diisi.',
            'latitude.numeric' => 'Latitude lokasi harus berupa angka.',
            'latitude.between' => 'Latitude lokasi harus berada dalam rentang -90 hingga 90.',
            'longitude.required' => 'Longitude lokasi harus diisi.',
            'longitude.numeric' => 'Longitude lokasi harus berupa angka.',
            'longitude.between' => 'Longitude lokasi harus berada dalam rentang -180 hingga 180.',
            'akurasi.required' => 'Akurasi lokasi harus diisi.',
            'akurasi.numeric' => 'Akurasi lokasi harus berupa angka.',
            'akurasi.min' => 'Akurasi lokasi tidak boleh kurang dari 0 meter.',
            'akurasi.max' => 'Akurasi lokasi tidak boleh lebih dari :max meter.',
            'foto.required' => 'Foto check-in/check-out harus diunggah.',
            'foto.image' => 'File yang diunggah harus berupa gambar.',
            'foto.mimes' => 'Format foto yang diperbolehkan: jpg, jpeg, png, webp.',
            'foto.max' => 'Ukuran foto maksimal '.(int) ceil(config('presensi.foto_maks_kb') / 1024).' MB.',
        ]);
    }

    private function jarakKeLokasi(OrderDetail $detail, float $latitude, float $longitude): int
    {
        $order = $detail->order;

        return app(PresensiTutorService::class)->jarakMeter(
            (float) $latitude,
            (float) $longitude,
            (float) $order->latitude_order,
            (float) $order->langitude_order
        );
    }

    private function validasiJarak(float $jarak): void
    {
        if ($jarak > (int) config('presensi.radius_meter')) {
            throw ValidationException::withMessages([
                'latitude' => 'Lokasi Anda berada di luar radius kelas.',
            ]);
        }
    }
}
