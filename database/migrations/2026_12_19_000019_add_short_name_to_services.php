<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddShortNameToServices extends Migration
{
    public function up()
    {
        // Singkatan untuk kartu di layar TV (maks. 14 karakter). Nilai awal kosong agar data lama tidak error;
        // diisi lewat seeder atau form admin. Kartu TV memakai nama lengkap bila masih kosong.
        Schema::table('services', function (Blueprint $table) {
            $table->string('short_name', 14)->default('')->after('name');
        });
    }

    public function down()
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn('short_name');
        });
    }
}
