<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateServiceSchedulesTable extends Migration
{
    public function up()
    {
        Schema::create('service_schedules', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->bigIncrements('id');
            $table->unsignedBigInteger('service_id');
            // ISO: 1 = Senin ... 7 = Minggu. Tidak ada baris = libur di hari itu.
            $table->unsignedTinyInteger('weekday');
            $table->time('open_time');
            $table->time('close_time');
            // Istirahat tetap (default 12:00-13:00 dari settings). Hanya menjeda PANGGILAN.
            $table->time('break_start')->nullable();
            $table->time('break_end')->nullable();
            $table->timestamps();

            $table->unique(['service_id', 'weekday']);
            $table->foreign('service_id')->references('id')->on('services')->onDelete('restrict');
        });
    }

    public function down()
    {
        Schema::dropIfExists('service_schedules');
    }
}
