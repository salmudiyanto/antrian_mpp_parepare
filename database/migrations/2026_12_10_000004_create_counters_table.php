<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateCountersTable extends Migration
{
    public function up()
    {
        Schema::create('counters', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->bigIncrements('id');
            $table->unsignedBigInteger('service_id');
            $table->unsignedTinyInteger('number');
            $table->string('name', 50);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['service_id', 'number']);
            $table->foreign('service_id')->references('id')->on('services')->onDelete('restrict');
        });
    }

    public function down()
    {
        Schema::dropIfExists('counters');
    }
}
