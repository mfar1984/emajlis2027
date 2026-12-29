<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Satu tempat bagi setiap orang yang hadir: [id meja, nombor kerusi dari 0], atau null jika belum duduk.
        Schema::table('rsvps', fn (Blueprint $table) => $table->json('places')->nullable()->after('seat_order'));

        // Keluarga yang sudah didudukkan kekal di kerusi yang sama seperti yang dipaparkan sebelum ini.
        // Lajur seat_table dan seat_order dibiarkan sebagai salinan pelan lama, dan tidak lagi dibaca.
        $next = [];

        foreach (DB::table('rsvps')->whereNotNull('seat_table')->orderBy('event_id')->orderByRaw('seat_order is null')->orderBy('seat_order')->orderByDesc('pax')->orderBy('name')->get(['id', 'event_id', 'seat_table', 'pax']) as $row) {
            $from = $next[$row->event_id][$row->seat_table] ?? 0;
            $next[$row->event_id][$row->seat_table] = $from + $row->pax;
            DB::table('rsvps')->where('id', $row->id)->update(['places' => json_encode(array_map(fn (int $seat) => [$row->seat_table, $seat], range($from, $from + $row->pax - 1)))]);
        }
    }

    public function down(): void
    {
        Schema::table('rsvps', fn (Blueprint $table) => $table->dropColumn('places'));
    }
};
