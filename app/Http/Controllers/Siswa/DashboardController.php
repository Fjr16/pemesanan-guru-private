<?php

namespace App\Http\Controllers\Siswa;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Student;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function rekapKelas(Request $request)
    {
        $filters = $this->rekapKelasFilters($request);

        if ($filters instanceof RedirectResponse) {
            return $filters;
        }

        $student = Auth::user()->student;

        if (! $student) {
            return view('pages.siswa.rekap-kelas', [
                'sessions' => collect(),
                ...$filters,
            ]);
        }

        $sessions = $this->filteredRekapKelasSessions($student, $filters);

        return view('pages.siswa.rekap-kelas', ['sessions' => $sessions, ...$filters]);
    }

    public function cetakRekapKelas(Request $request)
    {
        $filters = $this->rekapKelasFilters($request);

        if ($filters instanceof RedirectResponse) {
            return $filters;
        }

        $student = Auth::user()->student;
        $sessions = $student
            ? $this->filteredRekapKelasSessions($student, $filters)
            : collect();

        return Pdf::loadView('pages.siswa.rekap-kelas-pdf', [
            'sessions' => $sessions,
            ...$filters,
        ])
            ->setPaper('a4', 'landscape')
            ->download('jadwal-kelas-' . now()->format('Ymd-His') . '.pdf');
    }

    private function rekapKelasFilters(Request $request): array|RedirectResponse
    {
        $request->validate([
            'tanggal_mulai' => ['nullable', 'date_format:Y-m-d'],
            'tanggal_selesai' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $statusFilter = in_array($request->input('status'), ['all', 'menunggu', 'selesai'], true)
            ? $request->input('status')
            : 'all';
        $tutorName = trim((string) $request->input('tutor', ''));
        $startDate = $request->input('tanggal_mulai');
        $endDate = $request->input('tanggal_selesai');

        if ($startDate && $endDate) {
            $start = Carbon::parse($startDate);
            $end = Carbon::parse($endDate);

            if ($start->greaterThan($end)) {
                [$start, $end] = [$end, $start];
                $startDate = $start->toDateString();
                $endDate = $end->toDateString();
            }

            if ($end->diffInDays($start) > 30) {
                return back()->with('error', 'Rentang tanggal maksimal 1 bulan.');
            }
        }

        return compact('statusFilter', 'tutorName', 'startDate', 'endDate');
    }

    private function filteredRekapKelasSessions(Student $student, array $filters): Collection
    {
        $query = OrderDetail::query()
            ->whereHas('order', function ($orderQuery) use ($student) {
                $orderQuery->where('student_id', $student->id)
                    ->where(function ($statusQuery) {
                        $statusQuery->where('status', 'pending')
                            ->orWhere(function ($paidQuery) {
                                $paidQuery->where('status', 'confirmed')
                                    ->whereHas('payments', function ($paymentQuery) {
                                        $paymentQuery->where('status', 'paid');
                                    });
                            })
                            ->orWhere(function ($paidQuery) {
                                $paidQuery->where('status', 'complete')
                                    ->whereHas('payments', function ($paymentQuery) {
                                        $paymentQuery->where('status', 'paid');
                                    });
                            });
                    });
            })
            ->with(['order.tutor', 'order.payments', 'presensiTutor'])
            ->orderByDesc('tanggal')
            ->orderByDesc('jam_start');

        if ($filters['statusFilter'] === 'menunggu') {
            $query->where('status', 'pending');
        }

        if ($filters['statusFilter'] === 'selesai') {
            $query->where('status', 'completed');
        }

        if ($filters['tutorName'] !== '') {
            $query->whereHas('order.tutor', function ($tutorQuery) use ($filters) {
                $tutorQuery->where('name', 'like', '%' . $filters['tutorName'] . '%');
            });
        }

        if ($filters['startDate']) {
            $query->whereDate('tanggal', '>=', $filters['startDate']);
        }

        if ($filters['endDate']) {
            $query->whereDate('tanggal', '<=', $filters['endDate']);
        }

        return $query->get()->map(function ($detail) {
            $presensi = $detail->presensiTutor;
            $detail->display_status = match ($presensi?->status) {
                'pending' => 'Menunggu laporan tutor',
                'valid' => 'Kelas terlaksana',
                'review' => 'Perlu tinjauan admin',
                'anomaly' => 'Disanggah siswa',
                'rejected' => 'Presensi ditolak',
                'absent' => 'Tutor tidak check-in',
                default => $detail->status === 'completed' ? 'Selesai (laporan lama)' : 'Menunggu presensi',
            };
            $detail->display_status_class = match ($presensi?->status) {
                'valid' => 'success',
                'review', 'pending' => 'warning',
                'anomaly', 'rejected', 'absent' => 'danger',
                default => $detail->status === 'completed' ? 'success' : 'secondary',
            };
            $detail->display_kehadiran = match ($presensi?->status) {
                'absent' => 'Tidak hadir',
                'anomaly' => 'Disanggah siswa',
                'rejected' => 'Presensi tidak sah',
                default => $presensi?->checkin_at
                    ? 'Check-in tercatat'
                    : match ($detail->kehadiran) {
                        'hadir' => 'Hadir (laporan tutor)',
                        'alpha' => 'Tidak hadir (laporan tutor)',
                        default => 'Belum dikonfirmasi',
                    },
            };
            $detail->display_kehadiran_class = match ($presensi?->status) {
                'valid' => 'success',
                'review', 'pending' => 'warning',
                'anomaly', 'rejected', 'absent' => 'danger',
                default => match ($detail->kehadiran) {
                    'hadir' => 'success',
                    'alpha' => 'danger',
                    default => 'warning',
                },
            };
            $detail->display_student_confirmation = match ($presensi?->student_confirm) {
                'yes' => 'Siswa mengonfirmasi kelas berlangsung',
                'no' => 'Siswa menyangkal kelas berlangsung',
                default => $presensi?->checkout_at && $detail->status === 'completed'
                    ? 'Menunggu konfirmasi siswa'
                    : 'Belum dapat dikonfirmasi',
            };
            $detail->can_student_confirm = $detail->status === 'completed'
                && $presensi?->checkout_at
                && $presensi->student_confirm === 'pending'
                && ! in_array($presensi->status, ['rejected', 'absent'], true);
            $detail->display_time = $detail->jam_start . ' - ' . $detail->jam_end . ' WIB';
            $detail->display_tutor = $detail->order?->tutor?->name ?? '-';
            $detail->display_materi = $detail->materi ?: 'Belum ditentukan';
            $detail->display_tujuan = $detail->tujuan_pembelajaran ?: 'Belum dicatat oleh tutor';
            $detail->display_penilaian = $detail->penilaian ?: 'Belum ada penilaian tutor untuk sesi ini.';

            return $detail;
        });
    }

    public function index()
    {
        $user = Auth::user();
        $student = $user->student;

        if (!$student) {
            return view('pages.siswa.dashboard', [
                'stats'            => ['total_booking' => 0, 'pending' => 0, 'completed' => 0, 'cancelled' => 0],
                'pendingCount'     => 0,
                'upcomingSessions' => collect(),
                'favoriteTutors'   => collect(),
            ]);
        }

        $stats = [
            'total_booking' => Order::where('student_id', $student->id)->count(),
            'pending'       => Order::where('student_id', $student->id)->whereEffectiveStatus('pending')->count(),
            'completed'     => Order::where('student_id', $student->id)->whereEffectiveStatus('complete')->count(),
            'cancelled'     => Order::where('student_id', $student->id)->whereEffectiveStatus('canceled')->count(),
        ];

        $pendingCount = $stats['pending'];

        $upcomingSessions = Order::where('student_id', $student->id)
            ->whereIn('status', ['pending', 'confirmed'])
            ->where(function ($q) {
                $q->where('status', 'confirmed')
                    ->orWhere(function ($q2) {
                        $q2->where('status', 'pending')
                            ->where(function ($q3) {
                                $q3->whereNull('expired_at')
                                    ->orWhere('expired_at', '>=', now());
                            });
                    });
            })
            ->with(['tutor.user', 'tutor.tutorSubjects.subjectCategory', 'orderDetails'])
            ->latest()
            ->limit(5)
            ->get()
            ->map(function ($o) {
                $detail = $o->orderDetails->first();
                return [
                    'tutor_name' => $o->tutor->name ?? '-',
                    'mapel'      => $o->tutor->tutorSubjects->first()->subjectCategory->name ?? '-',
                    'hari'       => $detail ? Carbon::parse($detail->tanggal)->translatedFormat('l') : '-',
                    'jam'        => $detail ? $detail->jam_start : '-',
                    'status'     => $o->effective_status,
                ];
            })
            ->toArray();

        $favoriteTutors = Order::where('student_id', $student->id)
            ->selectRaw('tutor_id, COUNT(*) as total_sesi')
            ->groupBy('tutor_id')
            ->orderByDesc('total_sesi')
            ->limit(3)
            ->get()
            ->map(function ($row) {
                $tutor = \App\Models\Tutor::with('tutorSubjects.subjectCategory')->find($row->tutor_id);
                return [
                    'name'       => $tutor->name ?? '-',
                    'mapel'      => $tutor->tutorSubjects->first()->subjectCategory->name ?? '-',
                    'total_sesi' => $row->total_sesi,
                ];
            })
            ->toArray();

        return view('pages.siswa.dashboard', compact(
            'stats', 'pendingCount', 'upcomingSessions', 'favoriteTutors'
        ));
    }
}
