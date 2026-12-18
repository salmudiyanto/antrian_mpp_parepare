<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat tiket sekaligus sumber suara TV: TV menyimpan last_event_id dan
 * membunyikan event CALLED / RECALLED yang lebih baru.
 */
class CreateTicketEventsTable extends Migration
{
    public function up()
    {
        Schema::create('ticket_events', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->bigIncrements('id');
            $table->unsignedBigInteger('ticket_id');
            // ISSUED | CALLED | RECALLED | SERVING | DONE | SKIPPED | REACTIVATED | DEMOTED | CANCELLED
            $table->string('event_type', 20);
            $table->unsignedBigInteger('counter_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('note', 150)->nullable();
            $table->dateTime('created_at');

            $table->index(['event_type', 'id']);
            $table->index(['ticket_id', 'id']);
            $table->index('counter_id');
            $table->index('user_id');
            $table->foreign('ticket_id')->references('id')->on('tickets')->onDelete('restrict');
            $table->foreign('counter_id')->references('id')->on('counters')->onDelete('restrict');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('restrict');
        });
    }

    public function down()
    {
        Schema::dropIfExists('ticket_events');
    }
}
