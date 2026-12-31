<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Event;
use App\Models\Media;
use App\Models\Order;
use App\Models\Rsvp;
use App\Models\Song;
use App\Models\SongCategory;
use App\Models\SongLicence;
use App\Support\HallScreen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HallScreenTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Event $event;

    private string $home;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->customer = Customer::query()->create(['name' => 'Nadia', 'email' => 'nadia@contoh.my', 'phone' => '60123456789', 'locale' => 'ms']);
        $this->event = $this->makeEvent($this->customer);
        $this->home = "/events/{$this->event->id}/screen";
        $this->actingAs($this->customer, 'customer');
    }

    /** @param array<string, mixed> $rights */
    private function makeEvent(Customer $customer, array $rights = []): Event
    {
        $event = Event::query()->create(['customer_id' => $customer->id, 'name' => 'Hakim & Nadia', 'type' => 'walimatulurus', 'card' => 'mawar-senja', 'starts_at' => now('Asia/Kuala_Lumpur')->setTime(11, 0)->utc()]);
        $event->forceFill(['active' => true, 'plan' => 'basic', 'album_days' => 90, 'hall_display' => true, ...$rights])->save();

        return $event;
    }

    private function photo(?Event $event = null, string $kind = 'photo', bool $hidden = false): Media
    {
        Storage::disk('local')->put($path = 'majlis/'.uniqid().'.jpg', 'gambar');

        return ($event ?? $this->event)->media()->create(['kind' => $kind, 'disk' => 'local', 'path' => $path, 'mime' => 'image/jpeg', 'size' => 6, 'guest' => 'Faiz', 'table_label' => 'M4', 'hidden_at' => $hidden ? now() : null]);
    }

    private function screen(): string
    {
        return parse_url(HallScreen::url($this->event->refresh()), PHP_URL_PATH);
    }

    /** @return array{list<int>, list<string>} */
    private function live(): array
    {
        $items = $this->get($this->screen().'/items')->assertOk()->json('items');

        return [array_column($items['photos'], 'id'), array_column($items['wishes'], 'text')];
    }

    public function test_the_screen_opens_only_with_its_secret_link(): void
    {
        $photo = $this->photo();
        $url = $this->screen();
        auth('customer')->logout();
        $this->get($url)->assertOk()->assertHeader('X-Robots-Tag', 'noindex')->assertHeader('X-Frame-Options', 'DENY')->assertCookieMissing(config('session.cookie'));
        $this->get("$url/photos/$photo->id")->assertOk();

        // Album masih tertutup kepada tetamu, dan alamat kad tidak membuka skrin.
        $this->get("/k/{$this->event->slug}/album/$photo->id")->assertNotFound();
        $this->get("/screen/{$this->event->slug}")->assertNotFound();
        $this->get('/screen/aaaa-bbbb-cccc')->assertNotFound();

        $this->actingAs($this->customer, 'customer')->post("$this->home/link")->assertRedirect();
        foreach (['', '/items', "/photos/$photo->id"] as $path) {
            $this->get($url.$path)->assertNotFound();
        }
        $this->get($this->screen())->assertOk();

        foreach (['hall_display' => false, 'active' => false, 'plan' => null] as $field => $value) {
            $this->event->refresh()->forceFill(['hall_display' => true, 'active' => true, 'plan' => 'basic', $field => $value])->save();
            $this->get($this->screen())->assertNotFound();
        }
    }

    public function test_hidden_deleted_and_foreign_photos_never_reach_the_screen(): void
    {
        [$one, $two] = [$this->photo(), $this->photo()];
        $voice = $this->photo(kind: 'voice');
        $theirs = $this->photo($this->makeEvent($this->customer));
        $url = $this->screen();
        $this->assertSame([$two->id, $one->id], $this->live()[0]);

        foreach ([$voice, $theirs] as $other) {
            $this->get("$url/photos/$other->id")->assertNotFound();
        }

        $album = "/events/{$this->event->id}/album";
        $this->postJson("$album/$one->id", ['hidden' => true])->assertOk();
        $this->assertSame([$two->id], $this->live()[0]);
        $this->getJson("$this->home/items")->assertJsonPath('counts', ['waiting' => 0, 'showing' => 1, 'off' => 1]);
        $this->get("$url/photos/$one->id")->assertNotFound();
        $this->postJson("$album/$one->id", ['hidden' => false]);
        $this->assertSame([$two->id, $one->id], $this->live()[0]);
        $this->deleteJson("$album/$two->id")->assertOk();
        $this->assertSame([$one->id], $this->live()[0]);
    }

    public function test_hosts_approve_or_remove_each_item(): void
    {
        $photo = $this->photo();
        $wish = $this->event->rsvps()->create(['name' => 'Aina', 'reply' => 'yes', 'wish' => 'Tahniah', 'answered_at' => now()]);
        $mark = fn (string $kind, int $id, bool $show) => $this->postJson("$this->home/items", ['kind' => $kind, 'id' => $id, 'show' => $show])->assertOk();
        $this->get($this->home)->assertOk();
        $this->assertSame([[$photo->id], ['Tahniah']], $this->live());

        // Dibuang dari skrin, tetapi kekal dalam album.
        $mark('photo', $photo->id, false)->assertJsonPath('counts', ['waiting' => 0, 'showing' => 1, 'off' => 1]);
        $this->assertSame([[], ['Tahniah']], $this->live());
        $this->assertNull($photo->refresh()->hidden_at);
        $mark('photo', $photo->id, true);

        $this->post($this->home, ['screen_review' => 1, 'screen_wishes' => 1])->assertSessionHasNoErrors();
        $late = $this->photo();
        $this->assertSame([[$photo->id], []], $this->live());
        $this->getJson("$this->home/items")->assertJsonPath('counts', ['waiting' => 2, 'showing' => 1, 'off' => 0]);
        $mark('photo', $late->id, true);
        // Teks yang diubah selepas senarai dibaca tidak diluluskan oleh ketikan yang lama.
        $this->postJson("$this->home/items", ['kind' => 'wish', 'id' => $wish->id, 'show' => true, 'stamp' => HallScreen::stamp('Teks lama')])->assertOk();
        $this->assertNull($wish->refresh()->on_screen);
        $stale = Rsvp::query()->find($wish->id);
        $this->postJson("$this->home/items", ['kind' => 'wish', 'id' => $wish->id, 'show' => true, 'stamp' => HallScreen::stamp('Tahniah')])->assertOk();
        $this->assertSame([[$late->id, $photo->id], ['Tahniah']], $this->live());

        // Ucapan yang diubah selepas diluluskan menunggu semula.
        $stale->update(['wish' => 'Lain pula']);
        $this->assertSame([], $this->live()[1]);
        $this->assertNull($wish->refresh()->on_screen);

        $this->post($this->home, ['screen_review' => 0, 'screen_wishes' => 0]);
        $this->assertSame([], $this->live()[1]);
        $this->post($this->home, ['screen_review' => 0, 'screen_wishes' => 1]);
        $this->assertSame(['Lain pula'], $this->live()[1]);
        $this->event->refresh()->update(['wishes_on' => false]);
        $this->assertSame([], $this->live()[1]);
        $this->get($this->home)->assertOk()->assertSee('Ucapan dimatikan');

        // Album yang disemak dahulu: gambar tersorok menunggu, dan "Tunjuk" membukanya di kedua-dua tempat.
        $held = $this->photo(hidden: true);
        $this->assertNotContains($held->id, $this->live()[0]);
        $mark('photo', $held->id, true);
        $this->assertContains($held->id, $this->live()[0]);
        $this->assertNull($held->refresh()->hidden_at);
        $mark('photo', 99999, true);
    }

    public function test_a_removed_photo_can_be_deleted_for_good(): void
    {
        $photo = $this->photo();
        $board = $this->postJson("$this->home/items", ['kind' => 'photo', 'id' => $photo->id, 'show' => false])->assertOk();
        $this->get($this->home)->assertOk()->assertSee('Padam membuangnya dari kedua-duanya');

        // Butang Padam memakai alamat gambar yang sama seperti dalam senarai.
        $this->deleteJson($board->json('items.off.0.src'))->assertOk();
        $this->assertModelMissing($photo);
        Storage::disk('local')->assertMissing($photo->path);
        $this->getJson("$this->home/items")->assertJsonPath('counts', ['waiting' => 0, 'showing' => 0, 'off' => 0]);
    }

    public function test_the_screen_asks_cheaply_and_closes_after_the_event(): void
    {
        $this->photo();
        $url = $this->screen();
        $this->getJson("$this->home/items")->assertJson(['on' => false]);
        $version = $this->get("$url/items")->assertOk()->json('version');
        $this->getJson("$this->home/items")->assertJson(['on' => true]);
        $this->get("$url/items?v=$version")->assertNoContent();
        $photo = $this->photo();
        $this->get("$url/items?v=$version")->assertOk()->assertJsonPath('items.photos.0.id', $photo->id);

        // Projektor boleh diuji sebelum hari majlis.
        $this->travel(-5)->days();
        $this->get($url)->assertOk()->assertSee('Imbas untuk hantar gambar');
        $this->travelBack();
        $this->travel(2)->days();
        $this->get($url)->assertOk()->assertSee('sudah tamat')->assertDontSee("photos/$photo->id");
        $this->get("$url/items")->assertStatus(410);
        $this->get("$url/photos/$photo->id")->assertNotFound();
        $this->get($this->home)->assertOk()->assertSee('sudah tamat');
    }

    public function test_the_hall_screen_is_bought_for_one_event(): void
    {
        $event = $this->makeEvent($this->customer, ['hall_display' => false]);
        $order = Order::query()->create(['customer_id' => $this->customer->id, 'event_id' => $event->id, 'total' => 9900]);
        $order->items()->create(['kind' => 'plan', 'item' => 'basic', 'name' => 'Basic', 'list_price' => 9900, 'price' => 9900, 'terms' => ['days' => 90, 'events' => 1]]);
        $order->forceFill(['status' => Order::PAID, 'paid_at' => now()])->save();
        $home = "/events/$event->id/screen";

        // Belum dijual selagi tiada harga dalam panel admin.
        $this->get($home)->assertOk()->assertSee('Hubungi kami');
        $this->post("$home/buy")->assertForbidden();
        $this->get("$home/try")->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertSee('Mak Teh');
        $this->post($home, ['screen_review' => 1, 'screen_wishes' => 1])->assertForbidden();
        $this->getJson("$home/items")->assertForbidden();

        config(['site.addons.hall' => ['price' => 49, 'on' => true]]);
        $this->get($home)->assertSee('RM49');
        $pending = fn () => $event->orders()->where('status', Order::PENDING);
        $this->post("$home/buy")->assertRedirect();
        $first = $pending()->sole()->id;
        $this->post("$home/buy")->assertRedirect();
        $this->assertSame($first, $pending()->sole()->id);
        $this->assertSame(4900, $pending()->sole()->total);
        config(['site.addons.hall.price' => 59]);
        $this->post("$home/buy")->assertRedirect();
        $this->assertSame(5900, $pending()->sole()->total);

        $this->event->forceFill(['hall_display' => false])->save();
        $pending()->sole()->forceFill(['status' => Order::PAID, 'paid_at' => now()])->save();
        $event->refresh()->refreshRights();
        $this->assertSame([true, 'basic', 90], [$event->hall_display, $event->plan, $event->album_days]);
        $this->assertFalse($this->event->refresh()->hall_display);
        $this->get($home)->assertOk()->assertSee('/screen/'.$event->refresh()->screen_token);
        $this->post("$home/buy")->assertRedirect($home);
        $this->assertSame(0, $pending()->count());

        $bare = $this->makeEvent($this->customer, ['plan' => null, 'hall_display' => false]);
        $this->get("/events/$bare->id/screen")->assertOk()->assertSee('memerlukan kamera');
        $this->post("/events/$bare->id/screen/buy")->assertForbidden();
    }

    public function test_an_undated_event_shows_no_photos(): void
    {
        $photo = $this->photo();
        $this->event->update(['starts_at' => null]);
        $url = $this->screen();
        $this->get($url)->assertOk()->assertSee('Imbas untuk hantar gambar')->assertDontSee("photos/$photo->id");
        $this->assertSame([[], []], $this->live());
        $this->get("$url/photos/$photo->id")->assertNotFound();
        $this->get($this->home)->assertOk()->assertSee('Tetapkan tarikh majlis dahulu');
    }

    public function test_older_items_can_still_be_reached(): void
    {
        $this->event->media()->createMany(array_fill(0, 70, ['kind' => 'photo', 'disk' => 'local', 'path' => 'x.jpg', 'mime' => 'image/jpeg', 'size' => 1]));
        $this->getJson("$this->home/items")->assertJsonCount(60, 'items.showing')->assertJsonPath('counts.showing', 70);
        $this->getJson("$this->home/items?rows=120")->assertJsonCount(70, 'items.showing');
    }

    public function test_only_the_owner_controls_the_screen(): void
    {
        $photo = $this->photo();
        $this->actingAs(Customer::query()->create(['name' => 'Lain', 'email' => 'lain@contoh.my', 'phone' => '60123456780', 'locale' => 'ms']), 'customer');

        foreach (['', '/items', '/try'] as $path) {
            $this->get($this->home.$path)->assertNotFound();
        }
        foreach (['', '/items', '/link', '/buy'] as $path) {
            $this->post($this->home.$path)->assertNotFound();
        }

        $theirs = $this->makeEvent(auth('customer')->user());
        $this->postJson("/events/$theirs->id/screen/items", ['kind' => 'photo', 'id' => $photo->id, 'show' => false])->assertOk();
        $this->assertNull($photo->refresh()->on_screen);
    }

    public function test_the_host_picks_how_the_screen_looks(): void
    {
        $url = $this->screen();
        $this->assertSame('lampu', $this->event->refresh()->screen_style);
        $version = $this->get("$url/items")->json('version');
        $this->get($this->home)->assertOk()->assertSee('Tirai songket');

        // Skrin yang sedang dibuka mengetahui gaya baharu pada pertanyaan seterusnya.
        $this->post($this->home, ['screen_review' => 0, 'screen_wishes' => 1, 'screen_style' => 'songket'])->assertSessionHasNoErrors();
        $this->get("$url/items?v=$version")->assertOk()->assertJsonPath('items.style', 'songket');
        $this->get($url)->assertOk()->assertSee('data-style="songket"', false);
        $this->get("$this->home/try")->assertOk()->assertSee('data-style="songket"', false);

        // Setiap gaya ada nama dan lukisan kecil, di dashboard dan di skrin.
        foreach (HallScreen::STYLES as $style) {
            $this->get($this->home)->assertSee("value=\"$style\"", false)->assertDontSee("skrin.$style");
            $this->assertStringContainsString('<svg', Blade::render('<x-skrin.gaya :name="$style" />', ['style' => $style]));
            $this->assertNotSame("admin.events.screen_styles.$style", __("admin.events.screen_styles.$style"));
        }

        $this->post($this->home, ['screen_review' => 0, 'screen_wishes' => 1, 'screen_style' => 'lain'])->assertSessionHasErrors('screen_style');
        $this->assertSame('songket', $this->event->refresh()->screen_style);
    }

    public function test_the_screen_counts_photos_and_the_phones_that_sent_them(): void
    {
        foreach (['a', 'a', 'b'] as $device) {
            $this->photo()->forceFill(['device' => $device])->save();
        }
        $this->photo(hidden: true)->forceFill(['device' => 'c'])->save();
        $url = $this->screen();
        $items = $this->get("$url/items")->assertOk()->json('items');
        $this->assertSame([3, 2], $items['count']);

        $photo = $this->event->media()->first();
        Storage::disk('local')->put('majlis/kecil.jpg', 'kecil');
        $photo->update(['thumb' => 'majlis/kecil.jpg']);
        $this->assertSame('kecil', $this->get("$url/photos/$photo->id?small=1")->assertOk()->streamedContent());
        $this->assertSame('gambar', $this->get("$url/photos/$photo->id")->assertOk()->streamedContent());

        // Gambar yang dipusing mendapat nama baharu di skrin, jadi yang lama diganti serta-merta.
        $photo->update(['path' => 'majlis/01abcdefgh-p.jpg']);
        Storage::disk('local')->put($photo->path, 'dipusing');
        $this->assertContains("$photo->id-abcdefgh", array_column($this->get("$url/items")->assertOk()->json('items.photos'), 'id'));
        $this->assertSame('dipusing', $this->get("$url/photos/$photo->id-abcdefgh")->assertOk()->streamedContent());
    }

    public function test_every_photo_of_a_big_event_is_on_the_screen(): void
    {
        $first = $this->photo();
        $row = $first->getAttributes();
        unset($row['id']);
        Media::query()->insert(array_map(fn (int $i) => [...$row, 'upload_key' => "gambar-$i"], range(1, 310)));
        $url = $this->screen();
        $photos = $this->get("$url/items")->assertOk()->json('items.photos');
        $this->assertCount(311, $photos);
        $this->assertSame($first->id, end($photos)['id']);
        $this->get($url)->assertOk()->assertSee('photos\/:id', false);
    }

    public function test_the_hall_only_plays_songs_with_a_valid_licence(): void
    {
        $category = SongCategory::query()->first();
        $song = function (?string $until) use ($category) {
            Storage::disk('local')->put($path = 'lagu/'.uniqid().'.mp3', 'lagu');

            return Song::query()->create(['song_category_id' => $category->id, 'song_licence_id' => SongLicence::query()->create(['name' => 'Lesen', 'expires_on' => $until])->id, 'title' => 'Lagu '.($until ?? 'sah'), 'style' => 'Piano', 'seconds' => 60, 'path' => $path, 'published' => true]);
        };
        [$good, $old] = [$song(null), $song(now()->subMonth()->toDateString())];
        $url = $this->screen();
        auth('customer')->logout();
        $this->get($url)->assertOk()->assertSee('Lagu sah')->assertDontSee($old->title);
        $this->get("$url/songs/$good->id")->assertOk();
        $this->get("$url/songs/$old->id")->assertNotFound();
        $this->get("/screen/aaaa-bbbb-cccc/songs/$good->id")->assertNotFound();

        // Lagu yang sudah ada pada kad kekal, sama seperti pada kad itu sendiri.
        $this->event->update(['song_id' => $old->id]);
        $this->get("$url/songs/$old->id")->assertOk();
    }

    public function test_guests_are_told_their_photos_may_be_shown(): void
    {
        $this->get("/k/{$this->event->slug}/camera")->assertSee('mungkin dipaparkan di skrin dewan');
        $this->event->forceFill(['hall_display' => false])->save();
        $this->get("/k/{$this->event->slug}/camera")->assertDontSee('mungkin dipaparkan di skrin dewan');
    }
}
