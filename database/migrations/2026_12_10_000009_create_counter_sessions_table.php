<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateCounterSessionsTable extends Migration
{
    public function up()
    {
        Schema::create('counter_sessions', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->bigIncrements('id');
            $table->unsignedBigInteger('counter_id');
            $table->unsignedBigInteger('user_id');
            $table->date('queue_date');
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();
            // Diisi counter_id / user_id saat sesi aktif, NULL saat berakhir.
            // UNIQUE yang mengizinkan banyak NULL = "maksimal 1 sesi aktif" (tanpa partial index).
            $table->unsignedBigInteger('active_counter_key')->nullable()->unique();
            $table->unsignedBigInteger('active_user_key')->nullable()->unique();
            $table->timestamps();

            $table->index(['queue_date', 'user_id']);
            $table->index('counter_id');
            $table->index('user_id');
            $table->foreign('counter_id')->references('id')->on('counters')->onDelete('restrict');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('restrict');
        });
    }

    public function down()
    {
        Schema::dropIfExists('counter_sessions');
    }
}
