<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Satu baris per layanan per hari. Baris ini dikunci dengan SELECT ... FOR UPDATE
 * untuk penomoran tiket dan pemanggilan (MariaDB 10.1 tidak punya SKIP LOCKED).
 * Dibuat lazily: INSERT IGNORE lalu SELECT ... FOR UPDATE.
 */
class CreateServiceDayStateTable extends Migration
{
    public function up()
    {
        Schema::create('service_day_state', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->unsignedBigInteger('service_id');
            $table->date('queue_date');
            $table->unsignedInteger('last_seq')->default(0);
            $table->unsignedTinyInteger('consecutive_priority')->default(0);
            // Tutup Nomor manual oleh petugas/admin.
            $table->boolean('issuing_closed')->default(false);
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->string('closed_by_role', 20)->nullable();
            $table->string('closed_reason', 150)->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->timestamps();

            $table->primary(['service_id', 'queue_date']);
            $table->index('closed_by');
            $table->foreign('service_id')->references('id')->on('services')->onDelete('restrict');
            $table->foreign('closed_by')->references('id')->on('users')->onDelete('restrict');
        });
    }

    public function down()
    {
        Schema::dropIfExists('service_day_state');
    }
}
