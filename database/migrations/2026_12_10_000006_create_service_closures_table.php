<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateServiceClosuresTable extends Migration
{
    public function up()
    {
        Schema::create('service_closures', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->bigIncrements('id');
            // NULL = berlaku untuk semua layanan (libur umum). Duplikat dicegah di aplikasi.
            $table->unsignedBigInteger('service_id')->nullable();
            $table->date('closure_date');
            $table->string('reason', 150)->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->index(['closure_date', 'service_id']);
            $table->index('service_id');
            $table->index('created_by');
            $table->foreign('service_id')->references('id')->on('services')->onDelete('restrict');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('restrict');
        });
    }

    public function down()
    {
        Schema::dropIfExists('service_closures');
    }
}
