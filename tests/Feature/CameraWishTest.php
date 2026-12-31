<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Event;
use App\Support\Album;
use App\Support\EventForm;
use App\Support\HallScreen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Ucapan pada kamera acara tanpa kad, yang muncul di skrin dewan bersama gambar dan nama tetamu.
 */
class CameraWishTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-31 12:00:00');
        Storage::fake('local');
        $this->customer = new Customer(['name' => 'Nadia', 'email' => 'nadia@example.com', 'phone' => '0125550142', 'locale' => 'ms']);
        $this->customer->forceFill(['password' => 'rahsia-besar', 'email_verified_at' => now()])->save();
        $this->event = Event::query()->create(['customer_id' => $this->customer->id, 'name' => 'Countdown 2027', 'type' => 'countdown', 'starts_at' => '2026-12-31 03:00:00', ...EventForm::CAMERA_ONLY]);
        $this->event->forceFill(['active' => true, 'plan' => 'basic', 'album_days' => 90, 'hall_display' => true])->save();
    }

    /** @param array<string, mixed> $more */
    private function send(string $key, array $more = []): TestResponse
    {
        return $this->post("/k/{$this->event->slug}/camera", ['kind' => 'photo', 'device' => str_repeat('a', 32), 'key' => str_pad($key, 24, 'k'), 'file' => UploadedFile::fake()->image('x.jpg', 800, 600), ...$more]);
    }

    /** @return list<array<string, mixed>> */
    private function photos(): array
    {
        return $this->get(parse_url(HallScreen::url($this->event->refresh()), PHP_URL_PATH).'/items')->assertOk()->json('items.photos');
    }

    public function test_a_wish_reaches_the_screen_with_its_photo_and_can_be_skipped(): void
    {
        $this->send('a', ['guest' => 'Faiz'])->assertOk();
        $this->send('b', ['guest' => 'Aina', 'wish' => "  Selamat\ntahun baru <3 "])->assertOk();
        $this->send('c', ['guest' => 'Mei', 'wish' => str_repeat('祝', 300)])->assertOk();

        [$long, $wish, $plain] = $this->photos();
        $this->assertSame(['Faiz', false], [$plain['name'], array_key_exists('words', $plain)]);
        $this->assertSame(['Aina', 'Selamat tahun baru <3'], [$wish['name'], $wish['words']]);
        $this->assertSame(str_repeat('祝', 100), $long['words']);
    }

    public function test_the_switch_stops_the_question_and_hides_wishes(): void
    {
        $camera = "/k/{$this->event->slug}/camera";
        $this->send('a', ['guest' => 'Aina', 'wish' => 'Selamat tahun baru'])->assertOk();
        $this->get($camera)->assertOk()->assertSee('Tulis ucapan untuk gambar ini')->assertSee('Langkau')->assertSee('Letak nama (pilihan)');
        $this->actingAs($this->customer, 'customer')->get("/events/{$this->event->id}/screen")->assertOk()->assertSee(__('skrin.wishes.camera', locale: 'ms'))->assertDontSee(__('skrin.wishes.card', locale: 'ms'))->assertSee('Selamat tahun baru');

        $this->post("/events/{$this->event->id}/screen", ['screen_review' => 0, 'screen_wishes' => 0])->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('words', $this->photos()[0]);
        $this->get($camera)->assertOk()->assertDontSee('Tulis ucapan untuk gambar ini')->assertSee('Letak nama (pilihan)');
    }

    public function test_events_with_a_card_keep_their_wishes_on_the_card(): void
    {
        $this->event->update(['camera_only' => false]);
        $this->send('a', ['guest' => 'Aina', 'wish' => 'Selamat tahun baru'])->assertOk();
        $this->assertNull($this->event->media()->value('wish'));
        $this->get("/k/{$this->event->slug}/camera")->assertOk()->assertDontSee('Tulis ucapan untuk gambar ini');
    }

    public function test_the_host_reads_each_wish_once_in_the_album(): void
    {
        $this->send('a', ['guest' => 'Aina', 'wish' => 'Selamat tahun baru'])->assertOk();
        $this->send('b', ['guest' => 'Aina', 'wish' => 'Selamat tahun baru'])->assertOk();
        $this->send('c', ['wish' => 'Semoga sihat'])->assertOk();
        $this->assertSame(['Semoga sihat', 'Selamat tahun baru'], Album::wishes($this->event)->pluck('wish')->all());
        $this->actingAs($this->customer, 'customer')->get("/events/{$this->event->id}/album?show=greetings")->assertOk()->assertSee('Semoga sihat')->assertSee('Selamat tahun baru');
        $this->assertStringContainsString('Selamat tahun baru', $this->get("/events/{$this->event->id}/album/all.zip")->streamedContent());
    }
}
