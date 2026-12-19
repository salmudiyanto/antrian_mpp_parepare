<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Permintaan QR lewat WhatsApp: kode pendek pada pendaftaran, penghitung balasan/ubah nomor, dan kolom bantu di wa_outbox. */
class AddWaQrColumns extends Migration
{
    public function up()
    {
        Schema::table('online_registrations', function (Blueprint $table) {
            // Kode 6 karakter yang diketik pemohon ("QR 7K3F9A"). Unik per hari.
            $table->char('wa_code', 6)->nullable()->after('token');
            $table->unsignedTinyInteger('wa_replies')->default(0)->after('wa_code');
            $table->unsignedTinyInteger('phone_changes')->default(0)->after('wa_replies');
            $table->unique(['queue_date', 'wa_code'], 'online_reg_day_code_unique');
        });

        Schema::table('wa_outbox', function (Blueprint $table) {
            $table->unsignedBigInteger('registration_id')->nullable()->after('ticket_id');
            $table->string('media_url', 255)->nullable()->after('body');
            $table->foreign('registration_id')->references('id')->on('online_registrations')->onDelete('restrict');
        });
    }

    public function down()
    {
        Schema::table('wa_outbox', function (Blueprint $table) {
            $table->dropForeign(['registration_id']);
            $table->dropColumn(['registration_id', 'media_url']);
        });

        Schema::table('online_registrations', function (Blueprint $table) {
            $table->dropUnique('online_reg_day_code_unique');
            $table->dropColumn(['wa_code', 'wa_replies', 'phone_changes']);
        });
    }
}
