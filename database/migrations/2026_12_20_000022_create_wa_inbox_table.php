<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Pesan WhatsApp masuk (permintaan QR): idempotensi, pembatasan laju, dan audit. Disimpan 30 hari. */
class CreateWaInboxTable extends Migration
{
    public function up()
    {
        Schema::create('wa_inbox', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->bigIncrements('id');
            // "<pengirim>:<inboxid>" dari gateway; mencegah pesan yang sama diproses dua kali.
            $table->string('gateway_message_id', 100)->nullable()->unique();
            $table->string('phone', 20);
            $table->string('body', 500);
            // MATCHED | NO_CODE | UNKNOWN_CODE | PHONE_MISMATCH | EXPIRED | CLAIMED | LIMIT | RATE | DISABLED
            $table->string('result', 16)->default('NO_CODE');
            $table->boolean('replied')->default(false);
            $table->unsignedBigInteger('registration_id')->nullable();
            $table->timestamps();

            $table->index(['phone', 'created_at']);
            $table->index('created_at');
            $table->foreign('registration_id')->references('id')->on('online_registrations')->onDelete('restrict');
        });
    }

    public function down()
    {
        Schema::dropIfExists('wa_inbox');
    }
}
