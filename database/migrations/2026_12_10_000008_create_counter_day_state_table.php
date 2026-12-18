<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tutup Loket (istirahat / keluar loket). Tidak ada baris = loket terbuka.
 * Per hari, jadi otomatis "terbuka" lagi di hari berikutnya.
 */
class CreateCounterDayStateTable extends Migration
{
    public function up()
    {
        Schema::create('counter_day_state', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->unsignedBigInteger('counter_id');
            $table->date('queue_date');
            $table->boolean('is_closed')->default(false);
            $table->string('closed_reason', 150)->nullable();
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->timestamps();

            $table->primary(['counter_id', 'queue_date']);
            $table->index('closed_by');
            $table->foreign('counter_id')->references('id')->on('counters')->onDelete('restrict');
            $table->foreign('closed_by')->references('id')->on('users')->onDelete('restrict');
        });
    }

    public function down()
    {
        Schema::dropIfExists('counter_day_state');
    }
}
