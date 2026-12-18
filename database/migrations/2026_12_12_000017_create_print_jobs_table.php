<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreatePrintJobsTable extends Migration
{
    /**
     * Antrean cetak struk jalur ESC/POS. Satu salinan struk paling banyak satu pekerjaan (UNIQUE ticket_id + copy):
     * struk pertama copy=0, cetak ulang copy=1,2,... Struk yang sama tidak pernah tercetak dua kali. Gagal cetak tidak pernah menyentuh antrean pemohon.
     */
    public function up()
    {
        Schema::create('print_jobs', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->bigIncrements('id');
            $table->unsignedBigInteger('ticket_id');
            // 0 = struk pertama, >0 = cetak ulang ke-n (sama dengan tickets.reprint_count saat dibuat)
            $table->unsignedTinyInteger('copy')->default(0);
            // PENDING | PRINTING | DONE | FAILED
            $table->string('status', 10)->default('PENDING');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->dateTime('available_at');
            $table->dateTime('claimed_at')->nullable();
            $table->dateTime('printed_at')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->timestamps();

            $table->unique(['ticket_id', 'copy']);
            $table->index(['status', 'available_at']);
            $table->foreign('ticket_id')->references('id')->on('tickets')->onDelete('cascade');
        });
    }

    public function down()
    {
        Schema::dropIfExists('print_jobs');
    }
}
