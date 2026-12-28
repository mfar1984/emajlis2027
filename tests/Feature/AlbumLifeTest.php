<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Event;
use App\Models\Media;
use App\Models\Role;
use App\Models\Rsvp;
use App\Models\Staff;
use App\Notifications\AlbumEnding;
use App\Support\AlbumLife;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AlbumLifeTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        Notification::fake();
        File::delete(config('admin.settings_file'));
        $this->customer = Customer::query()->create(['name' => 'Nadia', 'email' => 'nadia@contoh.my', 'phone' => '60123456789', 'locale' => 'ms']);
        $this->customer->markEmailVerified();
        $this->event = Event::query()->create(['customer_id' => $this->customer->id, 'name' => 'Hakim & Nadia', 'type' => 'walimatulurus', 'album_view' => 'live', 'starts_at' => $this->at('2027-01-16 11:00')]);
        // Tempoh album tamat pada 16 April 2027.
        $this->event->forceFill(['active' => true, 'plan' => 'basic', 'album_days' => 90])->save();
        $this->photo($this->event, 1);
        $this->photo($this->event, 2);
        $this->event->rsvps()->create(['name' => 'Faiz', 'reply' => Rsvp::YES, 'pax' => 2, 'max' => 4, 'wish' => 'Selamat pengantin baru']);
    }

    protected function tearDown(): void
    {
        File::delete(config('admin.settings_file'));
        parent::tearDown();
    }

    private function at(string $when): CarbonImmutable
    {
        return CarbonImmutable::parse($when, 'Asia/Kuala_Lumpur')->utc();
    }

    private function photo(Event $event, int $n): Media
    {
        $files = ['path' => "majlis/$event->id/$n.jpg", 'thumb' => "majlis/$event->id/$n-kecil.jpg", 'untoned' => "majlis/$event->id/$n-asal.jpg"];
        array_map(fn (string $path) => Storage::disk('local')->put($path, 'x'), $files);

        return $event->media()->create([...$files, 'kind' => 'photo', 'disk' => 'local', 'mime' => 'image/jpeg', 'size' => 3, 'guest' => 'Faiz']);
    }

    /** Jalankan tugas harian pada satu tarikh. */
    private function on(string $day): void
    {
        $this->travelTo($this->at("$day 10:00"));
        $this->artisan('album:expire')->assertSuccessful();
    }

    private function sent(int $times): void
    {
        Notification::assertSentTimes(AlbumEnding::class, $times);
    }

    public function test_the_host_is_warned_twice_before_the_files_are_deleted(): void
    {
        $this->on('2027-04-01');
        $this->sent(0);
        $this->on('2027-04-02');
        $this->sent(1);
        $this->assertSame('2027-05-16', AlbumLife::keptUntil($this->event->refresh())->toDateString());

        $this->on('2027-05-08');
        $this->sent(1);
        $this->on('2027-05-09');
        $this->sent(2);
        $this->on('2027-05-16');
        $this->assertSame(2, $this->event->media()->count());

        $this->on('2027-05-17');
        $this->assertSame([0, 1, 2], [$this->event->media()->count(), $this->event->rsvps()->count(), AuditLog::query()->where('event', 'event_album_deleted')->sole()->changes[0]['old']]);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertNotNull($this->event->refresh()->album_deleted_at);
        $this->on('2027-06-30');
        $this->sent(2);

        $this->actingAs($this->customer, 'customer')->get("/events/{$this->event->id}/album")->assertOk()->assertSee('17 Mei 2027');
    }

    public function test_nothing_is_deleted_while_the_host_cannot_be_warned(): void
    {
        $this->customer->update(['email' => null]);
        $this->on('2028-01-01');
        $this->assertNull($this->event->refresh()->album_kept_until);
        $this->assertSame(1, AlbumLife::waiting());

        // E-mel yang lambat memberi tempoh penuh dari hari ia dihantar.
        $this->customer->update(['email' => 'nadia@contoh.my']);
        $this->customer->markEmailVerified();
        $this->on('2028-01-02');
        $this->assertSame(['2028-02-01', 0], [AlbumLife::keptUntil($this->event->refresh())->toDateString(), AlbumLife::waiting()]);

        // Peringatan terakhir yang lewat juga menolak tarikh itu.
        $this->customer->forceFill(['blocked_at' => now()])->save();
        $this->on('2028-03-01');
        $this->assertSame(2, $this->event->media()->count());
        $this->customer->forceFill(['blocked_at' => null])->save();
        $this->on('2028-03-02');
        $this->on('2028-03-09');
        $this->assertSame(2, $this->event->media()->count());
        $this->on('2028-03-10');
        $this->assertSame(0, $this->event->media()->count());
    }

    public function test_an_unconnected_or_failing_mail_server_blocks_deletion(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['mail.default' => 'log']);
        $this->assertSame('mail', AlbumLife::obstacle($this->event));
        $this->on('2027-06-01');
        $this->assertNull($this->event->refresh()->album_kept_until);
        $this->app->detectEnvironment(fn () => 'testing');

        Notification::swap(new ChannelManager($this->app));
        Mail::shouldReceive('mailer')->andThrow(new \RuntimeException('Tiada sambungan'));
        $this->on('2027-06-02');
        $this->assertNull($this->event->refresh()->album_kept_until);
        $this->assertSame(2, $this->event->media()->count());
    }

    public function test_a_blocked_customer_keeps_the_photos_until_they_can_download_them(): void
    {
        $this->on('2027-04-02');
        $this->on('2027-05-09');
        $this->customer->forceFill(['blocked_at' => now()])->save();
        $this->on('2027-06-01');
        $this->assertSame(2, $this->event->media()->count());
    }

    public function test_removing_the_email_after_both_warnings_still_stops_deletion(): void
    {
        $this->on('2027-04-02');
        $this->customer->update(['email' => null]);
        $this->on('2027-05-10');
        $this->assertSame(1, AlbumLife::waiting());
        $this->customer->update(['email' => 'nadia@contoh.my']);
        $this->customer->markEmailVerified();
        $this->on('2027-05-10');
        $this->sent(2);
        $this->customer->update(['email' => null]);
        $this->on('2027-06-01');
        $this->assertSame(2, $this->event->media()->count());
    }

    public function test_an_unconfirmed_address_is_not_a_warning(): void
    {
        $this->on('2027-04-02');
        $this->on('2027-05-09');
        // Alamat baharu belum disahkan, walaupun kedua-dua amaran sudah pergi ke alamat lama.
        $this->customer->update(['email' => 'nadai@contoh.my']);
        $this->on('2027-06-01');
        $this->assertSame([2, 'unverified'], [$this->event->media()->count(), AlbumLife::obstacle($this->event->refresh())]);

        $this->customer->markEmailVerified();
        $this->on('2027-06-02');
        $this->sent(3);
        $this->assertSame([2, '2027-07-02'], [$this->event->media()->count(), $this->event->refresh()->album_kept_until]);
    }

    public function test_staff_can_stop_a_deletion_that_has_started(): void
    {
        $this->on('2027-04-02');
        $this->on('2027-05-09');
        Media::deleted(fn () => Event::query()->find($this->event->id)->forceFill(['album_keep' => true])->save());
        $this->on('2027-05-17');
        $this->assertSame(1, $this->event->media()->count());
    }

    public function test_the_scheduler_writes_to_the_host_in_their_own_language(): void
    {
        $this->customer->update(['locale' => 'zh']);
        Notification::swap(new ChannelManager($this->app));
        $this->on('2027-04-02');
        $mail = app('mailer')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertStringContainsString('的照片', $mail->getSubject());
        $this->assertStringContainsString("/zh/events/{$this->event->id}/album", $mail->getHtmlBody());
    }

    public function test_changing_the_period_starts_the_warnings_again(): void
    {
        $this->on('2027-04-02');
        $this->on('2027-05-09');
        $this->event->refresh()->update(['name' => 'Hakim dan Nadia']);
        $this->assertNotNull($this->event->refresh()->album_kept_until);

        // Tarikh ditukar dan dikembalikan. Amaran lama tidak lagi dikira.
        $this->event->update(['starts_at' => $this->at('2027-02-16 11:00')]);
        $this->event->update(['starts_at' => $this->at('2027-01-16 11:00')]);
        $this->assertNull($this->event->refresh()->album_kept_until);
        $this->on('2027-05-20');
        $this->sent(3);
        $this->assertSame(['2027-06-19', 2], [$this->event->refresh()->album_kept_until, $this->event->media()->count()]);
    }

    public function test_staff_extend_an_album_or_keep_it(): void
    {
        $this->on('2027-04-20');
        $this->assertFalse($this->event->refresh()->guestsMayView());
        $url = "http://portal.localhost/events/{$this->event->id}/album";
        $role = Role::factory()->create(['permissions' => ['events.view']]);
        $this->actingAs(Staff::factory()->for($role)->create(), 'staff')->put($url, ['until' => '2027-08-01', 'keep' => false])->assertForbidden();

        $this->actingAs(Staff::factory()->administrator()->create(), 'staff');
        $this->put($url, ['until' => '2027-04-15', 'keep' => false])->assertSessionHasErrors('until');
        $this->put($url, ['until' => '2027-08-01', 'keep' => false])->assertSessionHasNoErrors();
        $this->assertSame(['2027-08-01', null, true], [$this->event->refresh()->albumUntil()->toDateString(), $this->event->album_kept_until, $this->event->guestsMayView()]);
        $this->assertSame('album_until', AuditLog::query()->where('event', 'event_album_updated')->sole()->changes[0]['field']);

        // Hari tambahan kekal apabila hak dikira semula, dan pilihan simpan menghentikan segalanya.
        $this->put($url, ['until' => '2027-08-01', 'keep' => true])->assertSessionHasNoErrors();
        $this->on('2029-01-01');
        $this->assertSame([2, 107], [$this->event->media()->count(), $this->event->refresh()->album_extra]);
    }

    public function test_turning_deletion_off_cancels_every_promise(): void
    {
        $this->on('2027-04-02');
        $this->on('2027-05-09');
        $this->actingAs(Staff::factory()->administrator()->create(), 'staff');
        $url = 'http://portal.localhost/settings/albums';
        $this->put($url, ['delete_albums' => true, 'album_grace' => 3])->assertSessionHasErrors('album_grace');
        $this->put($url, ['delete_albums' => false, 'album_grace' => 60])->assertSessionHasNoErrors();
        $this->assertNull($this->event->refresh()->album_kept_until);
        $this->on('2027-07-01');
        $this->sent(2);

        $this->put($url, ['delete_albums' => true, 'album_grace' => 60])->assertSessionHasNoErrors();
        $this->on('2027-07-02');
        $this->assertSame(['2027-08-31', 2], [$this->event->refresh()->album_kept_until, $this->event->media()->count()]);
        $this->get($url = 'http://portal.localhost/settings?tab=albums')->assertOk();
    }

    public function test_only_albums_with_photos_and_an_end_are_touched(): void
    {
        $empty = Event::query()->create(['customer_id' => $this->customer->id, 'name' => 'Kosong', 'type' => 'aqiqah', 'starts_at' => $this->at('2027-01-16 11:00')]);
        $empty->forceFill(['active' => true, 'plan' => 'basic', 'album_days' => 90])->save();
        $undated = Event::query()->create(['customer_id' => $this->customer->id, 'name' => 'Tiada tarikh', 'type' => 'aqiqah']);
        $undated->forceFill(['active' => true, 'plan' => 'basic', 'album_days' => 90])->save();
        $this->photo($undated, 9);
        $this->on('2027-04-02');
        $this->sent(1);
        $this->assertSame(1, $undated->media()->count());
    }

    public function test_the_dashboard_and_the_email_name_the_same_dates(): void
    {
        $this->actingAs($this->customer, 'customer');
        $this->travelTo($this->at('2027-03-01 09:00'));
        $this->get("/events/{$this->event->id}/album")->assertOk()->assertDontSee('Tempoh album tamat pada');
        // Hampir tamat tetapi belum diberi amaran: tiada tarikh pemadaman dijanjikan.
        $this->travelTo($this->at('2027-04-02 09:00'));
        $this->get("/events/{$this->event->id}/album")->assertSee('16 April 2027')->assertDontSee('16 Mei 2027')->assertSee('Kami hantar e-mel');
        $this->on('2027-04-02');
        $this->get("/events/{$this->event->id}/album")->assertSee('16 Mei 2027');
        $this->get("/events/{$this->event->id}")->assertSee('16 Mei 2027');

        Notification::assertSentTo($this->customer, AlbumEnding::class, function (AlbumEnding $mail) {
            app()->setLocale('ms');
            $message = $mail->toMail($this->customer);
            $this->assertStringContainsString('16 Mei 2027', $message->subject.implode(' ', $message->introLines));
            $this->assertStringContainsString("/events/{$this->event->id}/album", $message->actionUrl);

            return true;
        });
    }
}
