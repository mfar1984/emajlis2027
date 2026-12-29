<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Event;
use App\Models\Media;
use App\Models\Order;
use App\Models\Song;
use App\Models\SongCategory;
use App\Models\SongLicence;
use App\Support\Recap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RecapTest extends TestCase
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
        config(['site.addons.video' => ['price' => 39, 'on' => true]]);
        $this->customer = Customer::query()->create(['name' => 'Nadia', 'email' => 'nadia@contoh.my', 'phone' => '60123456789', 'locale' => 'ms']);
        $this->event = $this->makeEvent($this->customer);
        $this->home = "/events/{$this->event->id}/video";
        $this->actingAs($this->customer, 'customer');
    }

    private function makeEvent(Customer $customer): Event
    {
        $event = Event::query()->create(['customer_id' => $customer->id, 'name' => 'Hakim & Nadia', 'type' => 'walimatulurus', 'card' => 'mawar-senja', 'starts_at' => now()->subDay()]);
        $event->forceFill(['active' => true, 'plan' => 'basic', 'album_days' => 90, 'given_plan' => 'basic', 'given_days' => 90])->save();

        return $event;
    }

    /** @param array<string, mixed> $more */
    private function photo(array $more = [], ?Event $event = null): Media
    {
        $name = 'majlis/'.uniqid();
        Storage::disk('local')->put("$name.jpg", 'penuh');
        Storage::disk('local')->put("$name-kecil.jpg", 'kecil');
        $photo = ($event ?? $this->event)->media()->create(['kind' => 'photo', 'disk' => 'local', 'path' => "$name.jpg", 'thumb' => "$name-kecil.jpg", 'mime' => 'image/jpeg', 'size' => 5, 'device' => 'a']);
        $photo->forceFill($more)->save();

        return $photo;
    }

    /** @param array<string, mixed> $more */
    private function choose(array $photos, array $more = [])
    {
        return $this->postJson($this->home, ['photos' => $photos, 'song' => null, 'shape' => 'tall', 'title' => 'Kami', 'ending' => '', ...$more]);
    }

    public function test_the_page_is_hidden_until_the_video_is_sold_or_opened_by_staff(): void
    {
        config(['site.addons.video.on' => false]);
        $this->get($this->home)->assertNotFound();
        $this->get("/events/{$this->event->id}/more")->assertOk()->assertDontSee($this->home);

        $this->event->forceFill(['given_recap' => true])->save();
        $this->event->refreshRights();
        $this->assertTrue($this->event->refresh()->recap_on);
        $this->get($this->home)->assertOk()->assertDontSee('/video/buy');
        $this->get("/events/{$this->event->id}/more")->assertSee($this->home);

        config(['site.addons.video.on' => true]);
        $this->event->forceFill(['plan' => null])->save();
        $this->get($this->home)->assertNotFound();
    }

    public function test_the_host_can_turn_the_video_off_for_one_event(): void
    {
        $this->event->forceFill(['recap_on' => true])->save();
        $photo = $this->photo();
        $form = ['shots' => 15, 'film_tone' => 'choose', 'album_view' => 'private', 'album_review' => 0];
        $this->get("/events/{$this->event->id}/album")->assertOk()->assertSee('name="recap_show"', false)->assertSee($this->home);

        $this->post("/events/{$this->event->id}/album", [...$form, 'recap_show' => 0])->assertSessionHasNoErrors();
        $this->assertSame([false, true], [$this->event->refresh()->recap_show, $this->event->recap_on]);
        $this->get($this->home)->assertNotFound();
        $this->get("$this->home/photos/$photo->id")->assertForbidden();
        $this->post("$this->home/buy")->assertNotFound();
        $this->get("/events/{$this->event->id}/more")->assertOk()->assertDontSee($this->home);
        // Suisnya masih ada, supaya video boleh dihidupkan semula tanpa membayar lagi.
        $this->get("/events/{$this->event->id}/album")->assertSee('name="recap_show"', false)->assertDontSee($this->home);

        $this->post("/events/{$this->event->id}/album", [...$form, 'recap_show' => 1]);
        $this->get($this->home)->assertOk()->assertDontSee('/video/buy');

        // Tiada suis untuk sesuatu yang belum dijual.
        config(['site.addons.video.on' => false]);
        $this->event->forceFill(['recap_on' => false])->save();
        $this->get("/events/{$this->event->id}/album")->assertDontSee('recap_show"', false);
    }

    public function test_full_photos_open_only_after_payment(): void
    {
        $photo = $this->photo();
        $this->get($this->home)->assertOk()->assertSee('/video/buy')->assertSee('RM39');
        $this->assertSame('kecil', $this->get("$this->home/photos/$photo->id?small=1")->assertOk()->streamedContent());
        $this->get("$this->home/photos/$photo->id")->assertForbidden();

        $this->post("$this->home/buy")->assertRedirect();
        $order = $this->event->orders()->sole();
        $this->assertSame([3900, 'video'], [$order->total, $order->items->sole()->item]);
        // Tempahan yang belum dibayar digunakan semula.
        $this->post("$this->home/buy")->assertRedirect();
        $this->assertSame(1, $this->event->orders()->count());
        $this->assertFalse($this->event->refresh()->recap_on);

        $order->forceFill(['status' => Order::PAID, 'paid_at' => now()])->save();
        $this->event->refreshRights();
        $this->assertSame('penuh', $this->get("$this->home/photos/$photo->id")->assertOk()->streamedContent());
        $this->get($this->home)->assertDontSee('/video/buy');

        $order->forceFill(['status' => Order::REFUNDED])->save();
        $this->event->refreshRights();
        $this->get("$this->home/photos/$photo->id")->assertForbidden();
    }

    public function test_photos_the_host_took_away_never_enter_the_video(): void
    {
        $this->event->forceFill(['recap_on' => true])->save();
        [$one, $two, $three] = [$this->photo(), $this->photo(), $this->photo(['on_screen' => false])];
        $theirs = $this->photo(event: $this->makeEvent($this->customer));
        $hidden = $this->photo(['hidden_at' => now()]);
        $voice = $this->photo(['kind' => 'voice']);

        $choices = collect(Recap::choices($this->event))->keyBy('id');
        $this->assertSame([$one->id, $two->id, $three->id], $choices->keys()->all());
        // Yang dibuang dari skrin dewan tidak dipilih secara automatik, tetapi tuan rumah masih boleh memilihnya.
        $this->assertSame([true, true, false], $choices->pluck('pool')->all());

        $this->choose([$three->id, $one->id, $two->id, $theirs->id, $hidden->id, $voice->id])->assertOk()->assertExactJson(['photos' => [$one->id, $two->id, $three->id]]);

        foreach ([$theirs, $hidden, $voice] as $other) {
            $this->get("$this->home/photos/$other->id")->assertNotFound();
        }

        $two->forceFill(['hidden_at' => now()])->save();
        $one->delete();
        $this->assertSame([$three->id], Recap::saved($this->event->refresh())['photos']);
        $this->get("$this->home/photos/$two->id")->assertNotFound();
        $this->choose(range(1, Recap::MOST + 1))->assertUnprocessable();
    }

    public function test_only_licensed_songs_are_offered(): void
    {
        $category = SongCategory::query()->first();
        $song = function (string $title, ?string $until) use ($category) {
            $licence = SongLicence::query()->create(['name' => $title, 'holder' => 'Kami', 'expires_on' => $until]);

            return Song::query()->create(['song_category_id' => $category->id, 'song_licence_id' => $licence->id, 'title' => $title, 'seconds' => 60, 'path' => 'lagu.mp3', 'published' => true]);
        };
        [$old, $good, $card] = [$song('Lama', now()->subWeek()->toDateString()), $song('Baik', null), $song('Kad', null)];
        $this->event->update(['song_id' => $card->id]);
        $this->assertSame([$card->id, $good->id], Recap::songs($this->event)->pluck('id')->all());
        $this->assertSame($card->id, Recap::saved($this->event)['song']);

        $this->choose([], ['song' => $old->id]);
        $this->assertSame($card->id, Recap::saved($this->event->refresh())['song']);
        // Tuan rumah boleh memilih tanpa lagu.
        $this->choose([]);
        $this->assertNull(Recap::saved($this->event->refresh())['song']);
    }

    public function test_helpers_may_make_the_video_but_not_buy_it(): void
    {
        $helper = Customer::query()->create(['name' => 'Aina', 'email' => 'aina@contoh.my', 'phone' => '60123456780', 'locale' => 'ms']);
        $row = $this->event->helpers()->create(['name' => 'Aina', 'email' => 'aina@contoh.my', 'role' => 'all']);
        $row->forceFill(['customer_id' => $helper->id, 'joined_at' => now()])->save();
        $this->actingAs($helper, 'customer');
        $this->get($this->home)->assertNotFound();
        $this->post("$this->home/buy")->assertForbidden();

        $this->event->forceFill(['recap_on' => true])->save();
        $photo = $this->photo();
        $this->get($this->home)->assertOk();
        $this->choose([$photo->id])->assertOk();

        $row->update(['role' => 'view']);
        $this->get($this->home)->assertForbidden();
        $this->choose([$photo->id])->assertForbidden();
    }
}
