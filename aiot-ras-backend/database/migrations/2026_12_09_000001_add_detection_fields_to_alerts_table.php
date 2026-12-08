<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menambahkan penanda jenis peringatan tanpa mengubah perilaku peringatan
     * sensor yang sudah ada. Peringatan deteksi memakai kolom nullable berikut
     * dan tetap memakai kolom `parameter` lama (diisi `deteksi`).
     */
    public function up(): void
    {
        Schema::table('alerts', function (Blueprint $table): void {
            // sensor | detection
            $table->string('type', 20)->default('sensor')->after('pond_id');
            $table->string('detection_label', 50)->nullable()->after('parameter');
            $table->unsignedInteger('detection_count')->nullable()->after('detection_label');
            $table->dateTime('detection_last_seen_at')->nullable()->after('detection_count');

            // Mendukung pencarian peringatan deteksi aktif per label.
            $table->index(
                ['pond_id', 'type', 'detection_label', 'resolved_at'],
                'alerts_detection_active_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('alerts', function (Blueprint $table): void {
            $table->dropIndex('alerts_detection_active_index');
            $table->dropColumn([
                'type',
                'detection_label',
                'detection_count',
                'detection_last_seen_at',
            ]);
        });
    }
};
