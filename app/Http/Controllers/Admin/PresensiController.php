<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PresensiTutor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PresensiController extends Controller
{
    public function index()
    {
        $presensi = PresensiTutor::query()
            ->whereIn('status', ['review', 'anomaly'])
            ->with([
                'orderDetail.order.tutor.user',
                'orderDetail.order.student.user',
            ])
            ->latest()
            ->paginate(20);

        return view('pages.admin.presensi', compact('presensi'));
    }

    public function putuskan(Request $request, PresensiTutor $presensi): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:valid,rejected'],
        ]);

        DB::transaction(function () use ($presensi, $data) {
            $lockedPresensi = PresensiTutor::query()->lockForUpdate()->findOrFail($presensi->id);
            $detail = $lockedPresensi->orderDetail()->lockForUpdate()->firstOrFail();

            if (
                ! in_array($lockedPresensi->status, ['review', 'anomaly'], true)
                || $detail->status !== 'completed'
            ) {
                throw ValidationException::withMessages([
                    'status' => 'Hanya presensi yang perlu ditinjau yang dapat diputuskan.',
                ]);
            }

            $lockedPresensi->update(['status' => $data['status']]);
        });

        return back()->with('success', 'Keputusan presensi berhasil disimpan.');
    }
}
