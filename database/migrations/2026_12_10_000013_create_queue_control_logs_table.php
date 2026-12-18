<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateQueueControlLogsTable extends Migration
{
    public function up()
    {
        Schema::create('queue_control_logs', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->bigIncrements('id');
            $table->unsignedBigInteger('service_id');
            // Terisi untuk Tutup/Buka Loket.
            $table->unsignedBigInteger('counter_id')->nullable();
            $table->unsignedBigInteger('user_id');
            // CLOSE_ISSUING | OPEN_ISSUING | CLOSE_COUNTER | OPEN_COUNTER
            $table->string('action', 20);
            // ISTIRAHAT | KELUAR_LOKET | KUOTA_PENUH | KENDALA_SISTEM | LAINNYA
            $table->string('reason_code', 20)->nullable();
            $table->string('reason_note', 150)->nullable();
            $table->dateTime('created_at');

            $table->index(['service_id', 'created_at']);
            $table->index('counter_id');
            $table->index('user_id');
            $table->foreign('service_id')->references('id')->on('services')->onDelete('restrict');
            $table->foreign('counter_id')->references('id')->on('counters')->onDelete('restrict');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('restrict');
        });
    }

    public function down()
    {
        Schema::dropIfExists('queue_control_logs');
    }
}
