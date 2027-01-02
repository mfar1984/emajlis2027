<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Event;
use App\Support\CardLook;
use App\Support\HallScreen;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Rupa dan isi tambahan yang dipilih oleh pelanggan dalam Studio, dan apa yang tetamu lihat.
 */
class CardLookTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->customer = new Customer(['name' => 'Nadia', 'email' => 'nadia@contoh.my', 'phone' => '60123456789', 'locale' => 'ms']);
        $this->customer->forceFill(['password' => 'rahsia-besar'])->save();
        $this->actingAs($this->customer, 'customer');
    }

    /**
     * Bunga raya dilukis tanpa adegan 3D, jadi ujian di sini melihat latar, bukaan dan butang yang biasa.
     *
     * @param  array<string, mixed>  $values
     */
    private function event(array $values = []): Event
    {
        $event = Event::query()->create(['customer_id' => $this->customer->id, 'name' => 'Hakim & Nadia', 'type' => 'walimatulurus', 'card' => 'bunga-raya', 'starts_at' => '2027-01-01 03:00:00', 'venue' => 'Dewan', ...$values]);
        $event->forceFill(['active' => true, 'plan' => 'basic', 'album_days' => 90])->save();

        return $event;
    }

    /**
     * Simpanan daripada Studio: rupa dihantar sebagai JSON yang membawa perubahan sahaja.
     *
     * @param  array<string, mixed>  $look
     * @param  array<string, mixed>  $extra
     */
    private function dress(Event $event, array $look = [], array $extra = [])
    {
        return $this->postJson("/events/$event->id/card", ['card' => $event->card, 'name' => $event->name, 'type' => $event->type, 'locale' => $event->locale, 'rsvp_on' => 1, 'wishes_on' => 1, 'map_on' => 1, 'count_on' => 1, 'gift_on' => 0,
            'changed' => [''], ...$look ? ['look' => json_encode($look)] : [], ...$extra]);
    }

    private function photo(string $colour = '#ffffff'): UploadedFile
    {
        $image = imagecreatetruecolor(300, 400);
        imagefill($image, 0, 0, imagecolorallocate($image, ...sscanf($colour, '#%02x%02x%02x')));
        ob_start();
        imagejpeg($image);

        return UploadedFile::fake()->createWithContent('kami.jpg', ob_get_clean());
    }

    public function test_an_untouched_card_keeps_its_design(): void
    {
        $event = $this->event();
        $page = $this->get("/k/$event->slug")->assertOk()->assertSee('data-bukaan="sampul"', false)->assertSee('data-huruf="klasik"', false)
            ->assertSee('<b aria-hidden="true" >H &amp; N</b>', false);

        foreach (['--e-isi', '--k-paper:', 'kad-latar', 'kad-emb', 'data-pisah', __('jemput.counts', locale: 'ms'), 'Rejab', __('jemput.gallery', locale: 'ms')] as $new) {
            $this->assertStringNotContainsString($new, preg_replace('~<style>.*?</style>~s', '', $page->getContent()), $new);
        }

        // Menyimpan nama tidak menyentuh rupa.
        $this->dress($event, [], ['name' => 'Hakim & Sara', 'changed' => ['', 'name']])->assertOk();
        $this->assertNull($event->refresh()->look);
    }

    public function test_choices_reach_the_guest_and_returning_to_the_original_forgets_them(): void
    {
        $event = $this->event();
        $this->dress($event, ['font' => 'cinzel', 'size' => 'large', 'palette' => 'biru', 'opening' => 'surat', 'seal' => 'lilin', 'mark' => 'cincin', 'label' => 'Tekan sini', 'pulse' => false, 'motif' => 'songket', 'rule' => 'ornament'])
            ->assertOk()->assertJson(['clear' => true])->assertJsonPath('colours.paper', '#f8fbfd');
        $this->get("/k/$event->slug")->assertOk()->assertSee('data-bukaan="surat"', false)->assertSee('data-huruf="sendiri"', false)->assertSee('--h-nama:&#039;Cinzel&#039;', false)
            ->assertSee('--k-paper:#f8fbfd', false)->assertSee('data-segel="lilin"', false)->assertSee(CardLook::MARKS['cincin'], false)->assertSee('Tekan sini')->assertSee('data-tenang', false)->assertSee('data-pisah="ornament"', false);

        $this->dress($event, ['opening' => 'terus'])->assertOk();
        $this->get("/k/$event->slug")->assertDontSee('class="kad-seal"', false)->assertDontSee('class="kad-door"', false);

        // Label kosong ialah pilihan, tetapi butang masih bernama untuk pembaca skrin.
        $this->dress($event, ['opening' => null, 'label' => ''])->assertOk();
        $this->assertSame('', $event->refresh()->look['label']);
        $this->get("/k/$event->slug")->assertSee('aria-label="Buka kad"', false);

        $this->dress($event, CardLook::DEFAULTS)->assertOk();
        $this->assertNull($event->refresh()->look);
    }

    public function test_only_known_values_are_accepted(): void
    {
        $event = $this->event();

        foreach (['font' => 'comic', 'paper' => 'red;}body{display:none', 'cover' => "#ffffff\n", 'opening' => 'letup', 'motif' => 'tiada-kad', 'back_zoom' => 9, 'back_y' => 'x', 'art' => 'ya', 'hijri_shift' => 5, 'greeting' => str_repeat('a', 121), 'reply_by' => 'esok'] as $name => $value) {
            $this->dress($event, [$name => $value])->assertJsonValidationErrors("look.$name");
        }

        $this->dress($event, ['slug' => 'x'])->assertJsonValidationErrors('look');
        $this->dress($event, [], ['look' => 'bukan json'])->assertJsonValidationErrors('look');
        $this->assertNull($event->refresh()->look);
        $this->dress($event, ['greeting' => '<script>alert(1)</script>', 'formal' => true])->assertOk();
        $this->get("/k/$event->slug")->assertDontSee('<script>alert(1)', false)->assertSee('&lt;script&gt;alert(1)', false);
    }

    public function test_two_people_can_change_different_choices(): void
    {
        $event = $this->event();
        $this->dress($event, ['font' => 'lora'])->assertJsonValidationErrors('look.font');
        $this->dress($event, ['font' => 'pacifico'])->assertOk();
        $this->dress($event, ['opening' => 'buku'])->assertOk();
        $this->assertEquals(['font' => 'pacifico', 'opening' => 'buku'], $event->refresh()->look);
    }

    public function test_a_background_photo_picks_a_readable_name_colour(): void
    {
        $event = $this->event();
        $this->dress($event, ['back' => 'photo'], ['back_file' => $this->photo('#101010')])->assertOk()->assertJson(['has' => ['back' => true], 'clear' => true, 'colours' => ['cover' => '#ffffff']]);
        $first = $event->refresh()->look_files['back'];
        $this->get("/k/$event->slug")->assertSee('data-latar="photo"', false)->assertSee('/file/latar?v=', false);
        $this->get("/k/$event->slug/file/latar")->assertOk();

        // Gambar yang diganti dan yang dibuang tidak tertinggal di pelayan.
        $this->dress($event, [], ['back_file' => $this->photo('#fafafa')])->assertJsonPath('colours.cover', '#7c1220');
        Storage::disk('local')->assertMissing($first);
        $this->dress($event, ['cover' => '#ffffff', 'back_fade' => 0])->assertJson(['clear' => false]);
        $this->dress($event, $this->dress($event)->json('fix'))->assertJson(['clear' => true]);
        $this->dress($event, [], ['back_remove' => 1])->assertJson(['has' => ['back' => false]]);
        $this->assertSame([], Storage::disk('local')->allFiles("kad/$event->id"));
        $this->get("/k/$event->slug")->assertOk()->assertDontSee('data-latar', false);
        $this->get("/k/$event->slug/file/latar")->assertNotFound();
        $this->dress($event, [], ['back_file' => UploadedFile::fake()->create('a.svg', 5, 'image/svg+xml')])->assertJsonValidationErrors('back_file');
    }

    public function test_the_gallery_keeps_ten_photos_in_the_chosen_order(): void
    {
        $event = $this->event();

        for ($i = 0; $i < 11; $i++) {
            $gallery = $this->dress($event, [], ['gallery_file' => $this->photo()])->assertOk()->json('gallery');
        }

        $this->assertCount(10, $gallery);
        $this->assertCount(10, Storage::disk('local')->allFiles("kad/$event->id"));
        $ids = array_column($gallery, 'id');
        // Id yang tidak dikenali diabaikan, dan gambar yang tidak disebut kekal di hujung.
        $order = array_column($this->dress($event, [], ['gallery_order' => [$ids[2], 'entah', $ids[0]]])->json('gallery'), 'id');
        $this->assertSame([$ids[2], $ids[0], $ids[1], ...array_slice($ids, 3)], $order);
        $this->assertCount(9, $this->dress($event, [], ['gallery_remove' => $ids[0]])->json('gallery'));
        $this->get("/k/$event->slug/file/{$ids[0]}")->assertNotFound();
        $this->get("/k/$event->slug/file/{$ids[1]}")->assertOk();
        $this->get('/k/'.$this->event(['name' => 'Lain'])->slug."/file/{$ids[1]}")->assertNotFound();
        $this->get("/k/$event->slug")->assertSee("/file/{$ids[1]}", false);
        $this->dress($event, ['gallery' => false]);
        $this->get("/k/$event->slug")->assertDontSee("/file/{$ids[1]}", false);
        $event->refresh()->delete();
        $this->assertSame([], Storage::disk('local')->allFiles("kad/$event->id"));
    }

    public function test_the_full_invitation_hijri_date_and_reply_date_are_shown(): void
    {
        $event = $this->event();
        $this->dress($event, ['formal' => true, 'greeting' => 'Salam sejahtera', 'hosts1' => 'Ahmad bin Ali & Siti binti Abu', 'hosts2' => 'Osman & Aminah', 'full1' => 'Hakim bin Ahmad', 'full2' => 'Nadia binti Osman', 'hijri' => true, 'reply_by' => '2026-12-31', 'kind' => 'Majlis kesyukuran'])
            ->assertOk()->assertJson(['hijri' => '23 Rejab 1448H']);
        $this->travelTo('2026-12-29 04:00:00');
        $this->get("/k/$event->slug")->assertSee(['Salam sejahtera', 'Siti binti Abu', 'bersama', 'Aminah', 'Hakim bin Ahmad', 'Nadia binti Osman', '23 Rejab 1448H', 'Sila jawab sebelum 31 Disember 2026.', 'Majlis kesyukuran']);
        $this->assertSame('22 Rejab 1448H', $this->dress($event, ['hijri_shift' => -1])->json('hijri'));
        $this->assertNull(CardLook::hijri(null));
        $this->assertSame('1 Syawal 1447H', CardLook::hijri(CarbonImmutable::parse('2026-03-20', 'Asia/Kuala_Lumpur')));
    }

    public function test_a_hidden_wish_leaves_the_card_and_the_hall_screen(): void
    {
        $event = $this->event();
        $event->forceFill(['hall_display' => true])->save();
        $wish = $event->rsvps()->create(['name' => 'Faiz', 'wish' => 'Jual tiket murah', 'reply' => 'yes', 'pax' => 3, 'answered_at' => now()]);
        $url = "/events/$event->id/card/wish";
        $this->assertSame(1, HallScreen::wishes($event)->count());
        $this->postJson($url, ['id' => $wish->id, 'hide' => 1])->assertOk()->assertJson(['hidden' => true]);
        $this->get("/k/$event->slug")->assertDontSee('Jual tiket murah');
        $this->assertSame(0, HallScreen::wishes($event)->count());
        $this->get("/events/$event->id/card")->assertSee('Jual tiket murah');
        $this->postJson($url, ['id' => $wish->id, 'hide' => 0])->assertOk();
        $this->get("/k/$event->slug")->assertSee('Jual tiket murah')->assertDontSee(__('jemput.counts', locale: 'ms'));

        $this->dress($event, ['counts' => true])->assertOk();
        $this->get("/k/$event->slug")->assertSeeInOrder([__('jemput.counts', locale: 'ms'), '<b>3</b>', '<b>0</b>'], false);

        $other = $this->event()->rsvps()->create(['name' => 'Lain', 'wish' => 'Tahniah']);
        $this->postJson($url, ['id' => $other->id, 'hide' => 1])->assertNotFound();
    }

    public function test_the_studio_opens_in_every_language_with_and_without_a_fixed_design(): void
    {
        $event = $this->event(['look' => ['seal' => 'gambar', 'back' => 'photo']]);

        foreach (['ms' => '', 'en' => '/en', 'zh' => '/zh'] as $code => $prefix) {
            $this->customer->update(['locale' => $code]);

            foreach (['basic', null] as $plan) {
                $event->forceFill(['plan' => $plan, 'given_plan' => $plan ? null : 'card'])->save();
                $page = $this->get("$prefix/events/$event->id/card")->assertOk();
                $page->assertSee(['id="font"', 'id="gallery"', 'id="place"', 'cari-lokasi'], false)->assertDontSee(['studio.', 'jemput.'], true);
                $plan ? $page->assertSee('name="card"', false) : $page->assertDontSee('name="card"', false);
            }
        }

        $this->customer->update(['locale' => 'ms']);
        // Pelanggan yang membeli kad sahaja masih memilih rupa, tetapi bukan rekaan lain.
        $this->dress($event, ['font' => 'allura'], ['card' => 'putih-gading', 'changed' => ['', 'card']])->assertJsonValidationErrors('card');
        $this->dress($event, ['font' => 'allura'])->assertOk()->assertJson(['fixed' => true]);
        $this->get("/events/$event->id/preview")->assertOk()->assertSee('id="isi-kad"', false);
    }
}
