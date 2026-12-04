<?php

namespace App\Http\Controllers;

use App\enum\SchoolClassEnum;
use App\Models\Order;
use App\Models\SubjectCategory;
use App\Models\Tutor;
use Illuminate\Support\Facades\Auth;

class HomeController extends Controller
{
    public function index()
    {
        $mataPelajaran = SubjectCategory::where('is_active', true)
            ->withCount('tutorSubjects as tutor_count')
            ->orderBy('name')
            ->get()
            ->map(fn($sc) => (object)[
                'id'          => $sc->id,
                'nama'        => $sc->name,
                'icon'        => $sc->foto,
                'tutor_count' => $sc->tutor_count,
            ]);

        $tingkatan = SchoolClassEnum::cases();
        $user = Auth::user();
        $student = $user?->role === 'siswa' ? $user->student : null;
        $tingkatanTerpilih = SchoolClassEnum::tryFrom($student->school_class ?? '')?->value;

        $stats = [
            'total_tutor' => Tutor::where('status', 'active')->count(),
            'total_sesi'  => Order::where('status', 'complete')->count(),
            'kepuasan'    => 98,
        ];

        $tutors = Tutor::where('status', 'active')
            ->with(['user', 'tutorSubjects.subjectCategory'])
            ->withCount(['orders as session_count' => fn ($query) => $query->where('status', 'complete')])
            ->withAvg([
                'tutorRatings as avg_rating' => fn ($query) => $query
                    ->where('status', 'rated')
                    ->whereBetween('score', [1, 5]),
            ], 'score')
            ->withCount([
                'tutorRatings as review_count' => fn ($query) => $query
                    ->where('status', 'rated')
                    ->whereBetween('score', [1, 5]),
            ])
            ->orderByDesc('session_count')
            ->limit(6)
            ->get()
            ->map(fn($t) => (object)[
                'id'              => $t->id,
                'user'            => (object)['name' => $t->user->username ?? $t->name],
                'hourly_rate'     => $t->hourly_rate,
                'avg_rating'      => (float) ($t->avg_rating ?? 0),
                'review_count'    => (int) $t->review_count,
                'session_count'   => (int) $t->session_count,
                'experience_years'=> 0,
                'bio'             => $t->desc ?? 'Tutor berpengalaman siap membantu belajarmu.',
                'mataPelajaran'   => $t->tutorSubjects->map(fn($ts) => (object)['nama' => $ts->subjectCategory->name ?? '-']),
            ]);

        return view('home', compact('mataPelajaran', 'stats', 'tutors', 'tingkatan', 'tingkatanTerpilih'));
    }
}
