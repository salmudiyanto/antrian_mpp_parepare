<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateWaOutboxTable extends Migration
{
    public function up()
    {
        Schema::create('wa_outbox', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->bigIncrements('id');
            $table->unsignedBigInteger('ticket_id')->nullable();
            $table->string('phone', 20);
            // TICKET_ISSUED | NEAR_TURN | CALLED
            $table->string('message_type', 20);
            $table->text('body');
            // PENDING | PROCESSING | SENT | FAILED
            $table->string('status', 12)->default('PENDING');
            $table->unsignedTinyInteger('retry_count')->default(0);
            $table->dateTime('next_attempt_at')->nullable();
            $table->dateTime('locked_at')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->string('gateway_message_id', 100)->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            // Mencegah pesan ganda untuk event yang sama.
            $table->unique(['ticket_id', 'message_type'], 'wa_outbox_ticket_type_unique');
            // Dipakai worker.
            $table->index(['status', 'next_attempt_at'], 'wa_outbox_worker_index');
            $table->foreign('ticket_id')->references('id')->on('tickets')->onDelete('restrict');
        });
    }

    public function down()
    {
        Schema::dropIfExists('wa_outbox');
    }
}
