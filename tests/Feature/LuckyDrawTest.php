<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Event;
use App\Models\LuckyDraw;
use App\Models\Media;
use App\Models\Staff;
use App\Support\Draws;
use App\Support\HallScreen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LuckyDrawTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    private string $page;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->freezeSecond();
        Storage::fake('local');
        $customer = Customer::query()->create(['name' => 'Nadia', 'email' => 'nadia@contoh.my', 'phone' => '60123456789', 'locale' => 'ms']);
        $this->event = Event::query()->create(['customer_id' => $customer->id, 'name' => 'Hari Sukan', 'type' => 'hari-sukan', 'starts_at' => now(), 'camera_only' => true]);
        $this->event->forceFill(['active' => true, 'plan' => 'basic', 'album_days' => 90, 'hall_display' => true])->save();
        $this->page = "/events/{$this->event->id}/screen/draw";
        $this->actingAs($customer, 'customer');
    }

    private function photo(string $phone, ?string $guest = null, array $more = []): Media
    {
        $photo = $this->event->media()->make(['kind' => 'photo', 'disk' => 'local', 'path' => 'majlis/'.uniqid().'.jpg', 'mime' => 'image/jpeg', 'size' => 6, 'guest' => $guest, 'device' => str_repeat($phone, 64)]);
        $photo->forceFill($more)->save();

        return $photo;
    }

    private function pick(?string $prize = null): array
    {
        $board = $this->postJson($this->page, ['do' => 'pick', 'prize' => $prize])->assertOk()->json();
        $this->travel(Draws::LEAD + Draws::SPIN)->seconds();

        return $board;
    }

    private function live(): ?array
    {
        return $this->get(parse_url(HallScreen::url($this->event->refresh()), PHP_URL_PATH).'/items')->assertOk()->json('items.draw');
    }

    public function test_a_phone_that_won_never_wins_again_however_many_photos_it_sends(): void
    {
        foreach (range(1, 30) as $n) {
            $this->photo('a', 'Aina');
        }
        $this->photo('b', 'Farid');
        $this->photo('c');
        $this->getJson($this->page)->assertJsonPath('left', 3);

        foreach ([2, 1, 0] as $left) {
            $this->assertSame($left, $this->pick()['left']);
            // Gambar yang dihantar selepas menang tidak membuka peluang baharu.
            $this->photo($this->event->draws()->latest('id')->first()->device[0], 'Nama lain');
            $this->getJson($this->page)->assertJsonPath('left', $left);
        }

        $this->pick();
        $this->assertSame(3, LuckyDraw::query()->distinct()->count('device'));
        $this->assertSame(3, LuckyDraw::query()->count());

        // Mula semula membuka peluang kepada semua.
        $this->postJson($this->page, ['do' => 'reset'])->assertJsonPath('left', 3)->assertJsonPath('winners', []);
    }

    public function test_the_screen_shows_the_winner_and_the_host_sees_it_only_after_the_reveal(): void
    {
        $this->assertNull($this->live());
        $photo = $this->photo('a', null, ['table_label' => 'M4']);
        $this->photo('a', 'Aina', ['on_screen' => false]);
        $board = $this->postJson($this->page, ['do' => 'pick', 'prize' => ' Hamper '])->assertOk()->assertJsonPath('winners', [])->json();
        $this->assertSame(Draws::LEAD + Draws::SPIN, $board['wait']);
        $live = $this->live();
        $this->assertSame([$photo->id, null, 'M4', 'Hamper', (now()->timestamp + Draws::LEAD) * 1000], [$live['photo'], $live['name'], $live['table'], $live['prize'], $live['at']]);

        // Ketikan kedua semasa gambar berputar tidak memilih pemenang lain.
        $this->photo('b', 'Farid');
        $this->postJson($this->page, ['do' => 'pick'])->assertOk();
        $this->assertSame(1, LuckyDraw::query()->count());

        $this->travel(Draws::LEAD + Draws::SPIN)->seconds();
        $id = $this->getJson($this->page)->assertJsonPath('wait', 0)->assertJsonPath('winners.0.prize', 'Hamper')->json('winners.0.id');
        $this->postJson($this->page, ['do' => 'missed', 'id' => $id, 'missed' => true])->assertJsonPath('winners.0.missed', true)->assertJsonPath('left', 1);

        // Gambar yang disorok hilang dari skrin, dan tuan rumah boleh kembali kepada tayangan.
        $photo->update(['hidden_at' => now()]);
        $this->assertNull($this->live()['photo']);
        $this->postJson($this->page, ['do' => 'close'])->assertJsonPath('winners.0.shown', false);
        $this->assertNull($this->live());

        // Pemenang yang tidak ditutup hilang sendiri.
        $this->pick();
        $this->assertSame('Farid', $this->live()['name']);
        $this->travel(11)->minutes();
        $this->assertNull($this->live());
    }

    public function test_only_photos_allowed_on_the_screen_can_win(): void
    {
        $this->photo('a', 'Aina', ['hidden_at' => now()]);
        $this->photo('b', 'Farid', ['on_screen' => false]);
        $this->photo('c', 'Mei', ['kind' => 'voice']);
        $this->photo('d', 'Raj');
        $this->getJson($this->page)->assertJsonPath('left', 1);
        $this->event->update(['screen_review' => true]);
        $this->pick();
        $this->assertSame(0, LuckyDraw::query()->count());
    }

    public function test_it_needs_the_hall_screen_and_an_event_that_is_not_over(): void
    {
        $this->photo('a');
        $this->get($this->page)->assertOk()->assertSee('Cabutan bertuah')->assertDontSee('cabut.');
        $this->get("/events/{$this->event->id}/screen")->assertSee($this->page);
        $this->postJson($this->page, ['do' => 'lain'])->assertJsonValidationErrors('do');
        $this->postJson($this->page, ['do' => 'missed'])->assertJsonValidationErrors(['id', 'missed']);
        $this->pick();
        $this->travel(3)->days();
        $this->postJson($this->page, ['do' => 'pick'])->assertForbidden();
        $this->getJson($this->page)->assertJsonCount(1, 'winners');
        $this->event->forceFill(['hall_display' => false])->save();
        $this->get($this->page)->assertRedirect("/events/{$this->event->id}/screen");
        $this->postJson($this->page, ['do' => 'reset'])->assertForbidden();
    }

    public function test_staff_can_run_it_too_and_it_is_logged(): void
    {
        $this->photo('a', 'Aina');
        $this->page = "http://portal.localhost/events/{$this->event->id}/draw";
        $this->actingAs(Staff::factory()->administrator()->create(), 'staff');
        $this->get($this->page)->assertOk()->assertSee('Lucky draw');
        $this->pick();
        $this->getJson($this->page)->assertJsonPath('winners.0.name', 'Aina')->assertJsonPath('winners.0.src', fn (?string $src) => str_contains((string) $src, '/media/'));
        $this->assertSame(1, AuditLog::query()->where('event', 'event_updated')->count());
        $this->assertNotSame('admin.events.lucky_draws', __('admin.events.lucky_draws'));
    }
}
