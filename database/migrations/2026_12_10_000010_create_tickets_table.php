<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTicketsTable extends Migration
{
    public function up()
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->bigIncrements('id');
            $table->unsignedBigInteger('service_id');
            $table->date('queue_date');
            $table->unsignedInteger('seq');
            $table->string('ticket_number', 10);
            $table->char('public_token', 32)->unique();
            // online | kiosk
            $table->string('source', 10);

            // Wajib untuk laporan. Online: diisi di form. Kiosk: diisi petugas loket (syarat DONE).
            $table->string('customer_name', 100)->nullable();
            $table->unsignedBigInteger('name_filled_by')->nullable();
            // Format 628...; kosong untuk tiket kiosk.
            $table->string('phone', 20)->nullable();

            // LANSIA | DISABILITAS | IBU_HAMIL | NULL
            $table->string('priority_category', 20)->nullable();
            $table->boolean('is_priority')->default(false);
            // Urutan dalam kelas; awal = seq * 1000, memungkinkan sisip tiket terlewat.
            $table->unsignedBigInteger('queue_rank');

            // WAITING | CALLED | SERVING | DONE | SKIPPED | CANCELLED
            $table->string('status', 15)->default('WAITING');
            $table->unsignedBigInteger('counter_id')->nullable();
            $table->unsignedBigInteger('called_by')->nullable();
            $table->unsignedTinyInteger('call_count')->default(0);

            $table->dateTime('issued_at');
            $table->dateTime('first_called_at')->nullable();
            $table->dateTime('called_at')->nullable();
            $table->dateTime('serving_started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->dateTime('skipped_at')->nullable();

            $table->unsignedBigInteger('demoted_by')->nullable();
            $table->dateTime('demoted_at')->nullable();
            $table->string('created_ip', 45)->nullable();
            $table->timestamps();

            // Pengaman kedua anti nomor ganda.
            $table->unique(['service_id', 'queue_date', 'seq'], 'tickets_service_date_seq_unique');
            // Query "panggil berikutnya" dan hitung sisa antrian.
            $table->index(['service_id', 'queue_date', 'status', 'is_priority', 'queue_rank'], 'tickets_pick_next_index');
            // Monitor live admin / TV.
            $table->index(['queue_date', 'status'], 'tickets_date_status_index');
            // Aturan 1 WA = 1 tiket aktif per layanan.
            $table->index(['phone', 'service_id', 'queue_date', 'status'], 'tickets_phone_active_index');
            // Tiket yang sedang dipanggil/dilayani di loket.
            $table->index(['counter_id', 'status'], 'tickets_counter_status_index');
            $table->index('called_by');
            $table->index('name_filled_by');
            $table->index('demoted_by');

            $table->foreign('service_id')->references('id')->on('services')->onDelete('restrict');
            $table->foreign('counter_id')->references('id')->on('counters')->onDelete('restrict');
            $table->foreign('called_by')->references('id')->on('users')->onDelete('restrict');
            $table->foreign('name_filled_by')->references('id')->on('users')->onDelete('restrict');
            $table->foreign('demoted_by')->references('id')->on('users')->onDelete('restrict');
        });
    }

    public function down()
    {
        Schema::dropIfExists('tickets');
    }
}
