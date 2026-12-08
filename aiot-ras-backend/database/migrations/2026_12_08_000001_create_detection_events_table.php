<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Riwayat deteksi kesehatan ikan (kamera kolam dan sampel).
     *
     * detected_at disimpan dalam UTC. device_id boleh null karena deteksi
     * dari mode sampel dapat berasal dari unggahan tanpa perangkat kolam.
     */
    public function up(): void
    {
        Schema::create('detection_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pond_id')->constrained()->cascadeOnDelete();
            $table->foreignId('device_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('detected_at');
            $table->string('label', 50);
            // 0.000 - 1.000, divalidasi pada lapisan ingest.
            $table->decimal('confidence', 4, 3);
            $table->unsignedInteger('count')->default(1);
            $table->string('model_name', 100);
            $table->string('model_version', 30);
            $table->string('snapshot_path')->nullable();
            $table->string('source_mode', 10);
            $table->timestamp('created_at');

            $table->index(['pond_id', 'detected_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('detection_events');
    }
};
