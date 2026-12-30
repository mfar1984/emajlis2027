<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Event;
use App\Models\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CameraHoursTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->at('2026-12-29 20:00');
        $this->customer = Customer::query()->create(['name' => 'Aiman', 'email' => 'aiman@contoh.my', 'phone' => '60123456789', 'locale' => 'ms', 'email_verified_at' => now()]);
        $this->event = $this->event('kejohanan', '2026-12-29 07:00', 'lain');
    }

    private function event(string $name, string $at, string $type): Event
    {
        $event = Event::query()->create(['customer_id' => $this->customer->id, 'name' => $name, 'type' => $type, 'type_name' => 'Kejohanan', 'camera_only' => true, 'album_view' => 'live', 'starts_at' => CarbonImmutable::parse($at, 'Asia/Kuala_Lumpur')->utc()]);
        $event->forceFill(['active' => true, 'plan' => 'camera', 'album_days' => 30])->save();

        return $event;
    }

    private function at(string $time): void
    {
        $this->travelTo(CarbonImmutable::parse($time, 'Asia/Kuala_Lumpur'));
    }

    /** @param array<string, mixed> $data */
    private function host(array $data, ?Event $event = null): TestResponse
    {
        $event ??= $this->event;

        return $this->actingAs($this->customer, 'customer')->from("/events/$event->id")->post("/events/$event->id/album/hours", $data);
    }

    private function open(): bool
    {
        return $this->event->refresh()->cameraOpen();
    }

    /** @param array<string, mixed> $more */
    private function send(int $n, array $more = []): TestResponse
    {
        return $this->post("/k/{$this->event->slug}/camera", ['kind' => 'photo', 'device' => str_repeat('a', 32), 'key' => str_pad("a$n", 24, 'k'), 'file' => UploadedFile::fake()->image('x.jpg', 600, 400), ...$more]);
    }

    public function test_untouched_events_keep_their_hours(): void
    {
        foreach (['2026-12-28 23:59' => 'before', '2026-12-29 00:00' => 'open', '2026-12-30 01:39' => 'open', '2026-12-30 12:00' => 'open', '2026-12-30 12:01' => 'closed'] as $time => $state) {
            $this->at($time);
            $this->assertSame($state, $this->event->cameraState(), $time);
        }

        // Countdown melepasi tengah malam, dan gambar yang tersangkut diterima sehingga penghujung 7 Januari.
        $eve = $this->event('countdown', '2026-12-31 20:00', 'countdown');
        $this->at('2027-01-01 00:05');
        $this->assertTrue($eve->cameraOpen());
        $this->at('2027-01-07 23:59');
        $this->assertTrue($eve->takesUploads());
        $this->at('2027-01-09 00:00');
        $this->assertFalse($eve->takesUploads());
    }

    public function test_the_host_sets_the_hours_and_guests_are_told(): void
    {
        $this->host(['do' => 'set', 'from' => '2026-12-29T19:00', 'until' => '2026-12-29T22:30'])->assertSessionHasNoErrors();
        $this->assertTrue($this->open());
        $this->get("/events/{$this->event->id}")->assertOk()->assertSee('Ia ditutup sendiri pada 29 Disember, 10:30 malam.')->assertSee('Lanjutkan 3 jam');
        $this->get("/k/{$this->event->slug}/camera/state")->assertOk()->assertExactJson(['open' => true, 'left' => 9000, 'until' => '29 Disember, 10:30 malam']);

        $this->at('2026-12-29 22:31');
        $this->assertFalse($this->open());
        $this->get("/k/{$this->event->slug}/camera")->assertSee('sudah ditutup')->assertSee('Lihat album');
        $this->get("/k/{$this->event->slug}/camera/state")->assertExactJson(['open' => false, 'left' => null, 'until' => null]);
        // Skrin dewan dan cabutan bertuah tidak berhenti awal bersama kamera.
        $this->assertFalse($this->event->screenOver());

        $this->host(['do' => 'set', 'from' => '2026-12-30T08:00', 'until' => '2027-01-01T18:00'])->assertSessionHasNoErrors();
        $this->get("/k/{$this->event->slug}/camera")->assertSee('Kamera dibuka pada 30 Disember, 8:00 pagi');
        // Acara beberapa hari: skrin kekal selagi kamera dijadualkan terbuka.
        $this->at('2027-01-01 17:00');
        $this->assertTrue($this->open());
        $this->assertFalse($this->event->screenOver());

        $this->host(['do' => 'reset']);
        $this->assertSame([null, null, null], array_values($this->event->refresh()->only(['camera_from', 'camera_until', 'camera_closed_at'])));
    }

    public function test_close_reopen_and_extend(): void
    {
        $this->host(['do' => 'extend', 'hours' => 3])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-30 15:00', $this->event->refresh()->cameraClosesAt()->format('Y-m-d H:i'));

        $this->host(['do' => 'close'])->assertSessionHas('done', 'Kamera ditutup secara manual pada 29 Disember, 8:00 malam.');
        $this->assertFalse($this->open());
        $this->get("/events/{$this->event->id}")->assertSee('Buka semula')->assertDontSee('Tutup sekarang');

        // Disambung hingga masa tutup yang dijadualkan.
        $this->host(['do' => 'open']);
        $this->assertTrue($this->open());
        $this->assertSame('2026-12-30 15:00', $this->event->cameraClosesAt()->format('Y-m-d H:i'));

        // Selepas masanya tamat, ia dibuka untuk beberapa jam dari sekarang.
        $this->at('2026-12-31 09:00');
        $this->assertFalse($this->open());
        $this->host(['do' => 'extend', 'hours' => 1]);
        $this->assertTrue($this->open());
        $this->assertSame('2026-12-31 10:00', $this->event->cameraClosesAt()->format('Y-m-d H:i'));

        // Lama selepas acara, tempoh paling lama tidak menghalangnya.
        $this->at('2027-01-20 09:00');
        $this->host(['do' => 'open', 'hours' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($this->open());
        // Selepas tempoh album tamat, ia tidak boleh dibuka.
        $this->at('2027-02-10 09:00');
        $this->host(['do' => 'open', 'hours' => 1])->assertSessionHasErrors('until');
        $this->assertFalse($this->open());
    }

    public function test_the_camera_can_be_opened_early(): void
    {
        $later = $this->event('esok', '2027-01-03 10:00', 'lain');
        $this->host(['do' => 'open'], $later)->assertSessionHasNoErrors();
        $this->assertTrue($later->refresh()->cameraOpen());
        $this->assertSame('2027-01-04 12:00', $later->cameraClosesAt()->format('Y-m-d H:i'));

        $far = $this->event('lama lagi', '2027-02-03 10:00', 'lain');
        $this->host(['do' => 'open'], $far)->assertSessionHasErrors('from');
    }

    public function test_hours_that_make_no_sense_are_refused(): void
    {
        $set = fn (string $from, string $until, ?Event $event = null) => $this->host(['do' => 'set', 'from' => $from, 'until' => $until], $event);
        $set('2026-12-29T20:00', '2026-12-29T19:00')->assertSessionHasErrors('until');
        $set('2026-12-20T20:00', '2026-12-30T19:00')->assertSessionHasErrors('from');
        $set('2026-12-27T20:00', '2026-12-28T19:00')->assertSessionHasErrors('until');
        $set('2026-12-29T20:00', '2027-01-29T19:00')->assertSessionHasErrors('until');
        $set('esok', '')->assertSessionHasErrors(['from', 'until']);
        $this->host(['do' => 'extend', 'hours' => 500])->assertSessionHasErrors('hours');
        $this->assertNull($this->event->refresh()->camera_until);

        $eve = $this->event('countdown', '2026-12-31 20:00', 'countdown');
        $set('2026-12-31T20:00', '2027-01-01T00:00', $eve)->assertSessionHasErrors('until');
        $set('2026-12-31T20:00', '2027-01-01T01:00', $eve)->assertSessionHasNoErrors();
    }

    public function test_hours_move_with_the_event_date(): void
    {
        $this->host(['do' => 'set', 'from' => '2026-12-29T19:00', 'until' => '2026-12-30T01:00']);
        $this->host(['do' => 'close']);
        // Menukar jam sahaja tidak membuka semula kamera.
        $this->event->refresh()->update(['starts_at' => $this->event->starts_at->addHour()]);
        $this->assertNotNull($this->event->refresh()->camera_closed_at);
        $this->event->update(['starts_at' => $this->event->starts_at->addDays(2)]);
        $this->event->refresh();
        $this->assertSame(['2026-12-31 19:00', '2027-01-01 01:00', null], [$this->event->cameraOpensAt()->format('Y-m-d H:i'), $this->event->cameraClosesAt()->format('Y-m-d H:i'), $this->event->camera_closed_at]);
    }

    public function test_only_photos_taken_before_closing_are_accepted_afterwards(): void
    {
        $this->host(['do' => 'close']);
        $this->at('2026-12-29 21:00');
        $this->send(1, ['age' => 3700])->assertOk()->assertJsonPath('hours.open', false);
        $this->send(2, ['age' => 60])->assertForbidden()->assertJson(['closed' => true, 'left' => 14]);
        // Halaman yang dibuka sebelum versi ini tidak menghantar umur gambar.
        $this->send(3)->assertOk();
        $this->host(['do' => 'open']);
        $this->send(4, ['age' => 60])->assertOk()->assertJsonPath('hours.open', true);
        $this->assertSame(3, $this->event->media()->count());
    }

    public function test_only_people_who_may_change_the_album_control_the_camera(): void
    {
        $other = Customer::query()->create(['name' => 'Lain', 'email' => 'lain@contoh.my', 'phone' => '60123456780', 'locale' => 'ms']);
        $url = "/events/{$this->event->id}/album/hours";
        $this->actingAs($other, 'customer')->post($url, ['do' => 'close'])->assertNotFound();
        $this->event->helpers()->create(['name' => 'Lain', 'email' => 'lain@contoh.my', 'role' => 'view'])->forceFill(['customer_id' => $other->id, 'joined_at' => now()])->save();
        $this->actingAs($other, 'customer')->post($url, ['do' => 'close'])->assertForbidden();
        $this->get("/events/{$this->event->id}")->assertOk()->assertSee('Kamera sedang dibuka')->assertDontSee('Tutup sekarang');
        $this->assertTrue($this->open());
    }

    public function test_staff_close_the_camera_with_a_log(): void
    {
        $page = "http://portal.localhost/events/{$this->event->id}";
        $this->at('2026-12-30 01:39');
        $this->actingAs(Staff::factory()->administrator()->create(), 'staff');
        $data = $this->get($page)->assertOk()->viewData('page')['props'];
        $this->assertTrue($data['event']['camera']);
        $this->assertSame(['open', '2026-12-29T00:00', '2026-12-30T12:00', false], [$data['data']['hours']['state'], $data['data']['hours']['from'], $data['data']['hours']['until'], $data['data']['hours']['custom']]);

        $this->post("$page/hours", ['do' => 'close'])->assertRedirect();
        $this->assertFalse($this->open());
        $changes = AuditLog::query()->latest('id')->first()->changes;
        $this->assertSame([['field' => 'camera_closed_at', 'old' => null, 'new' => '2026-12-30 01:39']], $changes);

        $this->actingAs(Staff::factory()->create(), 'staff')->post("$page/hours", ['do' => 'open'])->assertForbidden();
        $this->assertFalse($this->open());
    }

    public function test_the_admin_list_keeps_an_event_while_its_camera_is_open(): void
    {
        $in = fn (string $tab) => Event::query()->during($tab)->pluck('name')->all();
        $this->at('2026-12-30 01:39');
        $this->assertSame([['kejohanan'], []], [$in('today'), $in('past')]);
        $this->event->forceFill(['camera_closed_at' => now()])->save();
        $this->assertSame([[], ['kejohanan']], [$in('today'), $in('past')]);
        $this->event->forceFill(['camera_closed_at' => null, 'camera_until' => now()->addDays(2)])->save();
        $this->at('2026-12-31 15:00');
        $this->assertSame([['kejohanan'], []], [$in('today'), $in('past')]);
        $this->at('2027-01-02 15:00');
        $this->assertSame([[], ['kejohanan']], [$in('today'), $in('past')]);
    }
}
