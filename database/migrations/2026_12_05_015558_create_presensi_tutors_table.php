<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('presensi_tutors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_detail_id')->unique()->constrained('order_details')->cascadeOnDelete();
            $table->timestamp('checkin_at')->nullable();
            $table->decimal('checkin_lat', 10, 7)->nullable();
            $table->decimal('checkin_lng', 10, 7)->nullable();
            $table->string('checkin_foto', 255)->nullable();
            $table->unsignedSmallInteger('checkin_akurasi')->nullable();
            $table->string('foto_hash')->nullable();
            $table->unsignedInteger('jarak_meter')->nullable();
            $table->timestamp('checkout_at')->nullable();
            $table->decimal('checkout_lat', 10, 7)->nullable();
            $table->decimal('checkout_lng', 10, 7)->nullable();
            $table->string('checkout_foto', 255)->nullable();
            $table->unsignedSmallInteger('durasi_menit')->nullable();
            $table->enum('student_confirm', ['pending', 'yes', 'no'])->default('pending');
            $table->timestamp('student_confirm_at')->nullable();
            $table->enum('status', ['pending', 'valid', 'review', 'rejected', 'anomaly', 'absent'])->default('pending');
            $table->timestamps();
            $table->index('foto_hash');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('presensi_tutors');
    }
};
