<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateOnlineRegistrationsTable extends Migration
{
    /**
     * Pendaftaran online. Pemohon mendaftar di web dan mendapat QR; NOMOR ANTREAN baru terbit
     * saat QR dipindai di kiosk (jadi urutan antrean = urutan kedatangan di MPP, bukan urutan mendaftar).
     */
    public function up()
    {
        Schema::create('online_registrations', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->bigIncrements('id');
            $table->unsignedBigInteger('service_id');
            $table->date('queue_date');
            $table->string('customer_name', 100);
            // Format 628...
            $table->string('phone', 20);
            // Isi QR (huruf kecil+angka). Rahasia: siapa yang memegangnya bisa mengambil nomor.
            $table->char('token', 32)->unique();
            // REGISTERED | CLAIMED ; "kedaluwarsa" dihitung dari expires_at, tidak disimpan
            $table->string('status', 10)->default('REGISTERED');
            $table->dateTime('expires_at');
            $table->unsignedBigInteger('ticket_id')->nullable();
            $table->dateTime('claimed_at')->nullable();
            $table->string('created_ip', 45)->nullable();
            $table->timestamps();

            // Aturan 1 WA = 1 pendaftaran aktif per layanan per hari.
            $table->index(['phone', 'service_id', 'queue_date', 'status'], 'online_reg_phone_active_index');
            $table->index(['service_id', 'queue_date']);
            $table->unique('ticket_id');
            $table->foreign('service_id')->references('id')->on('services')->onDelete('restrict');
            $table->foreign('ticket_id')->references('id')->on('tickets')->onDelete('restrict');
        });
    }

    public function down()
    {
        Schema::dropIfExists('online_registrations');
    }
}
