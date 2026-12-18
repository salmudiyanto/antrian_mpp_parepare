<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateAnnouncementsTable extends Migration
{
    public function up()
    {
        Schema::create('announcements', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->bigIncrements('id');
            $table->string('title', 100);
            $table->string('caption', 200)->nullable();
            // IMAGE atau VIDEO (varchar, bukan ENUM; lihat prinsip desain ERD).
            $table->string('media_type', 10);
            // Path relatif di storage/app/public/announcements, bukan URL penuh.
            $table->string('file_path', 191);
            $table->string('original_name', 150);
            $table->string('mime_type', 50);
            $table->unsignedInteger('file_size');
            // Lama tayang gambar (detik). Video diputar sampai selesai, kolom diabaikan.
            $table->unsignedSmallInteger('duration_seconds')->default(10);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            // Jendela tayang opsional; NULL = tanpa batas.
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
            $table->foreign('created_by')->references('id')->on('users')->onDelete('restrict');
        });
    }

    public function down()
    {
        Schema::dropIfExists('announcements');
    }
}
