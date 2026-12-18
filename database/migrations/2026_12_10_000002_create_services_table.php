<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateServicesTable extends Migration
{
    public function up()
    {
        Schema::create('services', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->bigIncrements('id');
            $table->string('code', 3)->unique();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->text('requirements')->nullable();
            // Setelah N panggilan prioritas berturut-turut, 1 reguler dipanggil.
            $table->unsignedTinyInteger('priority_ratio')->default(3);
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('services');
    }
}
