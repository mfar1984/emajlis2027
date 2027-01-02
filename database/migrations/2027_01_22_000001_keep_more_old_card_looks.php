<?php

use App\Support\CardCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Rekaan yang diganti dengan versi 3D di bawah nama yang sama. */
    private const REPLACED = ['mawar-senja', 'merah-bahagia', 'taman-zaitun', 'satu-garis', 'belon-pesta'];

    /**
     * Kad yang sudah aktif kekal dengan rupa yang dipilih oleh pelanggan, walaupun rekaannya kini berganti.
     */
    public function up(): void
    {
        $catalog = app(CardCatalog::class);

        foreach (self::REPLACED as $slug) {
            $events = DB::table('events')->where('card', $slug)->where('active', true)->whereNull('card_version');
            $sold = $events->exists();

            if ($sold || $catalog->isEdited($slug)) {
                $version = $catalog->supersede($slug);

                if ($sold) {
                    $events->update(['card_version' => $version]);
                }
            }
        }
    }
};
