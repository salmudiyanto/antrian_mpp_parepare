<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class RenameCountersToMeja extends Migration
{
    /**
     * Istilah baru: "Loket" = instansi/layanan, "Meja" = tempat petugas duduk. Hanya nama bawaan "Loket N"
     * (sama dengan nomor mejanya) yang diganti; nama yang sudah diubah admin tidak disentuh.
     */
    public function up()
    {
        DB::table('counters')->whereRaw("name = CONCAT('Loket ', number)")->update(['name' => DB::raw("CONCAT('Meja ', number)")]);
    }

    public function down()
    {
        DB::table('counters')->whereRaw("name = CONCAT('Meja ', number)")->update(['name' => DB::raw("CONCAT('Loket ', number)")]);
    }
}
