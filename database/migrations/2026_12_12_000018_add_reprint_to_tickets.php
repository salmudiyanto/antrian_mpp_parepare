<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddReprintToTickets extends Migration
{
    /** Cetak ulang struk di kiosk: jumlahnya dibatasi per tiket, waktu terakhir membuka halaman tiket kiosk. */
    public function up()
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->unsignedTinyInteger('reprint_count')->default(0);
            $table->dateTime('last_reprint_at')->nullable();
        });
    }

    public function down()
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn(['reprint_count', 'last_reprint_at']);
        });
    }
}