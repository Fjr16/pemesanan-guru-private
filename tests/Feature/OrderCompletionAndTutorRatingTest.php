<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Payment;
use App\Models\Student;
use App\Models\Tutor;
use App\Models\TutorRating;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OrderCompletionAndTutorRatingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('username');
            $table->string('email');
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role');
            $table->string('no_hp');
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->string('name');
            $table->date('tanggal_lhr');
            $table->string('alamat');
            $table->decimal('latitude_dom', 10, 7);
            $table->decimal('langitude_dom', 10, 7);
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('tutors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->string('name');
            $table->string('jenis_kelamin');
            $table->date('tanggal_lhr');
            $table->string('desc')->nullable();
            $table->string('job');
            $table->decimal('hourly_rate');
            $table->string('lokasi_mengajar');
            $table->string('domisili');
            $table->decimal('latitude', 10, 7);
            $table->decimal('langitude', 10, 7);
            $table->string('status');
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tutor_id');
            $table->foreignId('student_id');
            $table->string('status');
            $table->string('catatan')->nullable();
            $table->decimal('total_payment')->nullable();
            $table->string('alamat_order');
            $table->decimal('latitude_order', 10, 7);
            $table->decimal('langitude_order', 10, 7);
            $table->timestamp('expired_at')->nullable();
            $table->timestamps();
        });
        Schema::create('order_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id');
            $table->foreignId('tutor_schedule_id');
            $table->date('tanggal');
            $table->time('jam_start');
            $table->time('jam_end');
            $table->decimal('harga');
            $table->string('status');
            $table->string('kehadiran')->nullable();
            $table->timestamps();
        });
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id');
            $table->string('status');
            $table->timestamps();
        });
        Schema::create('presensi_tutors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_detail_id')->unique();
            $table->string('student_confirm')->default('pending');
            $table->string('status');
            $table->timestamps();
        });
        Schema::create('tutor_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id');
            $table->foreignId('tutor_id');
            $table->foreignId('student_id');
            $table->unsignedInteger('score')->default(0);
            $table->string('ulasan')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->boolean('is_appear')->default(false);
            $table->string('status')->default('pending');
            $table->timestamps();
        });
        Schema::create('tutor_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tutor_id');
            $table->foreignId('subject_category_id');
        });
        Schema::create('subject_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
    }

    public function test_absent_session_completes_order_and_creates_pending_rating(): void
    {
        $this->travelTo(now('Asia/Jakarta')->setDate(2026, 12, 10)->setTime(12, 0));
        $tutor = $this->createTutor();
        $student = $this->createStudent();
        $order = $this->createOrder($tutor, $student);

        Payment::forceCreate([
            'order_id' => $order->id,
            'status' => 'paid',
        ]);

        OrderDetail::create([
            'order_id' => $order->id,
            'tutor_schedule_id' => 1,
            'tanggal' => '2026-12-09',
            'jam_start' => '09:00:00',
            'jam_end' => '10:00:00',
            'harga' => 100000,
            'status' => 'completed',
            'kehadiran' => 'hadir',
        ]);

        $absentSession = OrderDetail::create([
            'order_id' => $order->id,
            'tutor_schedule_id' => 2,
            'tanggal' => '2026-12-09',
            'jam_start' => '10:00:00',
            'jam_end' => '11:00:00',
            'harga' => 100000,
            'status' => 'pending',
        ]);

        $this->artisan('presensi:mark-absent')->assertSuccessful();

        $this->assertDatabaseHas('presensi_tutors', [
            'order_detail_id' => $absentSession->id,
            'status' => 'absent',
        ]);
        $this->assertDatabaseHas('order_details', [
            'id' => $absentSession->id,
            'status' => 'completed',
            'kehadiran' => 'alpha',
        ]);
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'complete',
        ]);
        $this->assertDatabaseHas('tutor_ratings', [
            'order_id' => $order->id,
            'tutor_id' => $tutor->id,
            'student_id' => $student->id,
            'status' => 'pending',
        ]);
    }

    public function test_tutor_search_returns_rated_averages_and_sorts_by_them(): void
    {
        $student = $this->createStudent();
        $lowerRatedTutor = $this->createTutor();
        $higherRatedTutor = $this->createTutor();
        $lowerRatedOrder = $this->createOrder($lowerRatedTutor, $student, 'complete');
        $higherRatedOrder = $this->createOrder($higherRatedTutor, $student, 'complete');

        TutorRating::create([
            'order_id' => $lowerRatedOrder->id,
            'tutor_id' => $lowerRatedTutor->id,
            'student_id' => $student->id,
            'score' => 3,
            'status' => 'rated',
        ]);
        TutorRating::create([
            'order_id' => $higherRatedOrder->id,
            'tutor_id' => $higherRatedTutor->id,
            'student_id' => $student->id,
            'score' => 5,
            'status' => 'rated',
        ]);
        TutorRating::create([
            'order_id' => $lowerRatedOrder->id,
            'tutor_id' => $lowerRatedTutor->id,
            'student_id' => $student->id,
            'score' => 0,
            'status' => 'pending',
        ]);

        $response = $this->getJson(route('api.tutor.search', ['sort' => 'rating']));

        $response->assertOk()
            ->assertJsonPath('data.0.id', $higherRatedTutor->id)
            ->assertJsonPath('data.0.rating', 5)
            ->assertJsonPath('data.0.rating_count', 1)
            ->assertJsonPath('data.1.id', $lowerRatedTutor->id)
            ->assertJsonPath('data.1.rating', 3)
            ->assertJsonPath('data.1.rating_count', 1);
    }

    private function createTutor(): Tutor
    {
        $user = User::factory()->create(['role' => 'tutor']);

        return Tutor::forceCreate([
            'user_id' => $user->id,
            'name' => $user->username,
            'jenis_kelamin' => 'Pria',
            'tanggal_lhr' => '1990-01-01',
            'job' => 'Pengajar',
            'hourly_rate' => 100000,
            'lokasi_mengajar' => 'offline',
            'domisili' => 'Jakarta',
            'latitude' => -6.2,
            'langitude' => 106.8,
            'status' => 'active',
        ]);
    }

    private function createStudent(): Student
    {
        $user = User::factory()->create(['role' => 'siswa']);

        return Student::forceCreate([
            'user_id' => $user->id,
            'name' => $user->username,
            'tanggal_lhr' => '2010-01-01',
            'alamat' => 'Jakarta',
            'latitude_dom' => -6.2,
            'langitude_dom' => 106.8,
        ]);
    }

    private function createOrder(Tutor $tutor, Student $student, string $status = 'confirmed'): Order
    {
        return Order::create([
            'tutor_id' => $tutor->id,
            'student_id' => $student->id,
            'status' => $status,
            'alamat_order' => 'Jakarta',
            'latitude_order' => -6.2,
            'langitude_order' => 106.8,
        ]);
    }
}
