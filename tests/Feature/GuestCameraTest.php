<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Event;
use App\Models\Media;
use App\Support\Album;
use App\Support\ScreenDecor;
use App\Support\Settings;
use App\Support\ShareFrame;
use App\Support\StrayFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

class GuestCameraTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Event $event;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->customer = Customer::query()->create(['name' => 'Nadia', 'email' => 'nadia@contoh.my', 'phone' => '60123456789', 'locale' => 'ms']);
        $this->event = Event::query()->create(['customer_id' => $this->customer->id, 'name' => 'Hakim & Nadia', 'type' => 'walimatulurus', 'card' => 'mawar-senja', 'starts_at' => now('Asia/Kuala_Lumpur')->setTime(11, 0)->utc(), 'shots' => 3,
            'floor' => [['id' => 't4', 'kind' => 'table', 'shape' => 'round', 'label' => 'M4', 'tag' => 'Rakan sekolah', 'seats' => 10, 'role' => 'guest', 'x' => 0, 'y' => 0, 'turn' => 0]]]);
        $this->event->forceFill(['active' => true, 'plan' => 'basic', 'album_days' => 90])->save();
        $this->url = "/k/{$this->event->slug}";
    }

    /** @param array<string, mixed> $changes */
    private function send(int $n = 1, array $changes = [], string $phone = 'a'): TestResponse
    {
        return $this->post("$this->url/camera", ['kind' => 'photo', 'guest' => 'Faiz', 'device' => str_repeat($phone, 32), 'key' => str_pad("$phone$n", 24, 'k'), 'tone' => 'mono', 'table' => 't4', 'file' => UploadedFile::fake()->image('x.jpg', 1200, 900), ...$changes]);
    }

    /** Fail palsu Laravel mempercayai namanya, jadi jenis fail di sini dikesan daripada isinya seperti muat naik sebenar. */
    private function raw(string $content): UploadedFile
    {
        file_put_contents($path = tempnam(sys_get_temp_dir(), 'suara'), $content);

        return new UploadedFile($path, 'suara', null, null, true);
    }

    private function sound(): UploadedFile
    {
        return $this->raw(hex2bin('1a45dfa39f4286810142f7810142f2810442f381084282847765626d42878104428581021853806701ffffffffffffff').str_repeat("\0", 200));
    }

    public function test_a_photo_is_kept_toned_and_original_without_location_data(): void
    {
        // JPEG dengan tanda EXIF: orientasi 6 (telefon menegak) dan teks yang mewakili lokasi.
        $file = UploadedFile::fake()->image('x.jpg', 1200, 900);
        $jpeg = $file->getContent();
        $tiff = "II*\0\x08\0\0\0\x02\0\x0e\x01\x02\0\x0c\0\0\0\x26\0\0\0\x12\x01\x03\0\x01\0\0\0\x06\0\0\0\0\0\0\0LOKASIRAHSIA";
        $exif = "Exif\0\0$tiff";
        $marked = substr($jpeg, 0, 2)."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);

        $this->send(1, ['file' => UploadedFile::fake()->createWithContent('x.jpg', $marked)])->assertOk()->assertJson(['left' => 2, 'full' => false]);
        $photo = $this->event->media()->sole();
        $this->assertSame(['photo', 'local', 'Faiz', 'M4', 'mono', null], [$photo->kind, $photo->disk, $photo->guest, $photo->table_label, $photo->tone, $photo->hidden_at]);

        foreach (['path', 'untoned', 'thumb'] as $which) {
            $this->assertStringNotContainsString('LOKASIRAHSIA', Storage::disk('local')->get($photo->$which));
        }

        [$width, $height] = getimagesizefromstring(Storage::disk('local')->get($photo->untoned));
        $this->assertSame([900, 1200], [$width, $height]);
        $this->assertNotSame(Storage::disk('local')->get($photo->path), Storage::disk('local')->get($photo->untoned));

        $photo->delete();
        $this->assertSame([], Storage::disk('local')->allFiles('majlis'));
    }

    public function test_a_retouched_photo_keeps_the_untouched_one_beside_it(): void
    {
        $this->get("$this->url/camera")->assertSee('Cantik')->assertSee('Kekal hidup')->assertSee('role="slider"', false)->assertSee('retouch', false);
        $before = UploadedFile::fake()->image('asal.jpg', 1000, 700);
        $this->event->update(['film_tone' => 'plain']);
        $this->send(1, ['original' => $before])->assertOk();
        $photo = $this->event->media()->sole();
        $size = fn (string $path) => array_slice(getimagesizefromstring(Storage::disk('local')->get($path)), 0, 2);
        $this->assertSame([[1200, 900], [1000, 700]], [$size($photo->path), $size($photo->untoned)]);

        // Salinan asal yang rosak tidak menghilangkan gambar tetamu.
        $this->send(2, ['original' => UploadedFile::fake()->createWithContent('x.jpg', '<?php echo 1;')])->assertOk();
        $this->assertNull($this->event->media()->latest('id')->first()->untoned);
        $this->send(3, ['original' => 'teks'])->assertOk();
        $this->assertSame(3, $this->event->media()->count());
    }

    /** Jalur jingga legap sebagai ganti cap sebenar, yang dilukis oleh telefon. */
    private function strip(int $width, int $height): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 122, 46));
        imagepng($image, $path = tempnam(sys_get_temp_dir(), 'cap'));

        return new UploadedFile($path, 'cap.png', null, null, true);
    }

    public function test_guests_share_photos_with_the_event_frame_and_screen_logos(): void
    {
        // Tanpa skrin dewan, tuan rumah tidak boleh mengurus logo, jadi tiada logo pada frame.
        ScreenDecor::save($this->event, ['logo_file' => UploadedFile::fake()->image('l.png', 300, 100), 'back_file' => UploadedFile::fake()->image('b.jpg', 1600, 900)]);
        $decor = ScreenDecor::of($this->event->refresh());
        $logo = $decor['logos'][0]['id'];
        $this->assertSame([], ShareFrame::of($this->event)['logos']);
        $this->get("$this->url/logo/$logo")->assertNotFound();

        $this->event->forceFill(['hall_display' => true])->save();
        $this->get("$this->url/camera")->assertOk()->assertSee('x-data="kongsi(', false)->assertSee($logo);
        $this->get("$this->url/logo/$logo")->assertOk();
        // Latar skrin dewan bukan logo.
        $this->get("$this->url/logo/{$decor['file']}")->assertNotFound();
        $this->actingAs($this->customer, 'customer')->get("/events/{$this->event->id}/try-camera")->assertOk()->assertSee('x-data="kongsi(', false);

        // Gambar dalam R2 dihantar terus untuk frame, tetapi hanya apabila album dibuka.
        $this->send()->assertOk();
        $photo = $this->event->media()->sole();
        $this->get("$this->url/album/$photo->id?share=1")->assertNotFound();
        $this->event->update(['album_view' => 'live']);
        Storage::fake('r2')->put($photo->path, 'isi');
        $photo->forceFill(['disk' => 'r2'])->save();
        $this->assertSame('isi', $this->get("$this->url/album/$photo->id?share=1")->assertOk()->streamedContent());
        $this->get("$this->url/album")->assertOk()->assertSee('x-data="kongsi(', false);

        // Reka bentuk asal ikut jenis acara, sehingga tuan rumah memilihnya.
        $this->assertSame(['emas', 'filem'], [$this->event->photo_frame, (new Event(['camera_only' => true]))->photo_frame]);
        $form = ['shots' => 5, 'film_tone' => 'choose', 'album_view' => 'live', 'album_review' => 0];
        $this->post("/events/{$this->event->id}/album", [...$form, 'photo_frame' => 'polaroid'])->assertSessionHasNoErrors();
        $this->assertSame('polaroid', ShareFrame::of($this->event->refresh())['style']);
        $this->post("/events/{$this->event->id}/album", [...$form, 'photo_frame' => 'lain'])->assertSessionHasErrors('photo_frame');

        // Tuan rumah menutupnya.
        $this->post("/events/{$this->event->id}/album", ['shots' => 5, 'film_tone' => 'choose', 'photo_share' => 0, 'album_view' => 'live', 'album_review' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($this->event->refresh()->photo_share);
        $this->get("$this->url/camera")->assertDontSee('x-data="kongsi(', false);
        $this->get("$this->url/album")->assertDontSee('x-data="kongsi(', false);
        $this->get("$this->url/logo/$logo")->assertNotFound();
    }

    public function test_the_stamp_is_printed_after_the_tone_and_never_on_the_original(): void
    {
        $orange = function (string $path, int $x, int $y): bool {
            $colour = imagecolorat(imagecreatefromstring(Storage::disk('local')->get($path)), $x, $y);

            return ($colour >> 16 & 255) > 200 && ($colour & 255) < 110;
        };
        $this->event->update(['shots' => 9]);

        // Melintang: tengah tepi bawah. Tona mono tidak menukar warna cap.
        $this->send(1, ['stamp' => $this->strip(500, 60)])->assertOk();
        $photo = $this->event->media()->sole();
        $this->assertTrue($orange($photo->path, 600, 870));
        $this->assertFalse($orange($photo->path, 600, 800));
        $this->assertFalse($orange($photo->untoned, 600, 870));

        // Tegak: tengah tepi kanan. Tanpa tona pun, salinan tanpa cap disimpan.
        $this->event->update(['film_tone' => 'plain']);
        $tall = fn () => UploadedFile::fake()->image('x.jpg', 900, 1200);
        $this->send(2, ['tone' => 'plain', 'file' => $tall(), 'stamp' => $this->strip(60, 500)])->assertOk();
        $photo = $this->event->media()->latest('id')->first();
        $this->assertTrue($orange($photo->path, 870, 600));
        $this->assertFalse($orange($photo->untoned, 870, 600));

        // Cap yang rosak atau menutup gambar diabaikan, tetapi gambarnya disimpan.
        foreach ([$this->strip(900, 800), UploadedFile::fake()->createWithContent('x.png', 'teks'), 'teks'] as $n => $bad) {
            $this->send(3 + $n, ['tone' => 'plain', 'file' => $tall(), 'stamp' => $bad])->assertOk();
            $this->assertNull($this->event->media()->latest('id')->first()->untoned);
        }

        // Tuan rumah menutupnya: telefon lama yang masih menghantar cap tidak mengubah gambar.
        $this->event->update(['photo_stamp' => false]);
        $this->send(6, ['tone' => 'plain', 'file' => $tall(), 'stamp' => $this->strip(60, 500)])->assertOk();
        $this->assertFalse($orange($this->event->media()->latest('id')->first()->path, 870, 600));
        $this->actingAs($this->customer, 'customer')->post("/events/{$this->event->id}/album", ['shots' => 9, 'film_tone' => 'choose', 'photo_stamp' => 1, 'album_view' => 'private', 'album_review' => 0])->assertSessionHasNoErrors();
        $this->assertTrue($this->event->refresh()->photo_stamp);
    }

    public function test_film_runs_out_per_phone_and_retries_do_not_count_twice(): void
    {
        $this->send(1)->assertOk();
        $this->send(1)->assertOk()->assertJson(['left' => 2]);
        $this->send(2)->assertOk();
        $this->send(3)->assertOk()->assertJson(['left' => 0]);
        $this->send(4)->assertStatus(409)->assertJson(['full' => true]);
        $this->send(1, phone: 'b')->assertOk()->assertJson(['left' => 2]);
        $this->assertSame(4, $this->event->media()->count());
        $this->assertCount(12, Storage::disk('local')->allFiles('majlis'));

        // Nota suara ada kiraannya sendiri.
        $this->send(5, ['kind' => 'voice', 'file' => $this->sound(), 'seconds' => 99])->assertOk();
        $voice = $this->event->media()->where('kind', 'voice')->sole();
        $this->assertSame([30, 'audio/webm', null], [$voice->seconds, $voice->mime, $voice->tone]);

        config(['site.camera.most' => 5]);
        $this->send(1, phone: 'c')->assertStatus(409);
    }

    public function test_the_host_can_turn_voice_notes_off_and_keep_the_old_ones(): void
    {
        $voice = fn (int $n) => $this->send($n, ['kind' => 'voice', 'tone' => null, 'seconds' => 12, 'file' => $this->sound()]);
        $voice(1)->assertOk();
        $this->get("$this->url/camera")->assertOk()->assertSee('x-ref="suara"', false);

        $form = ['shots' => 3, 'film_tone' => 'choose', 'album_view' => 'private', 'album_review' => 0];
        $album = "/events/{$this->event->id}/album";
        $this->actingAs($this->customer, 'customer')->post($album, [...$form, 'voice_on' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($this->event->refresh()->voice_on);

        $this->get("$this->url/camera")->assertOk()->assertDontSee('x-ref="suara"', false)->assertDontSee('openVoice');
        // Halaman yang sudah lama terbuka tidak boleh menghantar suara, tetapi gambar masih diterima.
        $voice(2)->assertForbidden();
        $this->send(3)->assertOk();
        $this->assertSame(['voice', 'photo'], $this->event->media()->orderBy('id')->pluck('kind')->all());
        $this->get("$album?show=greetings")->assertOk()->assertSee('d-voice');

        $this->event->media()->where('kind', 'voice')->sole()->delete();
        $this->get("$album?show=greetings")->assertOk()->assertDontSee(__('album.voices.none'));

        $this->post($album, [...$form, 'voice_on' => 1]);
        $voice(4)->assertOk();
    }

    public function test_only_real_photos_and_sounds_are_taken(): void
    {
        $bad = [
            ['file' => UploadedFile::fake()->createWithContent('x.jpg', '<?php echo 1;')],
            ['file' => UploadedFile::fake()->createWithContent('x.jpg', '<svg xmlns="http://www.w3.org/2000/svg"><script/></svg>')],
            ['file' => UploadedFile::fake()->image('x.png', 500, 500)],
            ['file' => UploadedFile::fake()->image('x.jpg', 3200, 200)],
            ['kind' => 'voice', 'file' => $this->raw('<html><script>alert(1)</script></html>')],
            ['kind' => 'video'], ['guest' => ''], ['device' => 'pendek'], ['key' => ['x']], ['file' => 'teks'], ['device' => ['x']],
        ];

        foreach ($bad as $changes) {
            $this->send(1, $changes)->assertStatus(422);
        }

        $this->assertSame(0, Media::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles('majlis'));
        // Meja yang tidak wujud diabaikan, dan tona mesti salah satu yang dibenarkan tuan rumah.
        $this->event->update(['film_tone' => 'plain']);
        $this->send(1, ['table' => 'tiada'])->assertOk();
        $photo = $this->event->media()->sole();
        $this->assertSame([null, 'plain', null], [$photo->table_label, $photo->tone, $photo->untoned]);
    }

    public function test_original_is_always_offered_and_chosen_first(): void
    {
        // Pilihan tona yang disimpan dalam panel admin sebelum ini tidak menyebut Original.
        config(['site.tones' => ['classic', 'mono']]);
        $this->get("$this->url/camera")->assertOk()->assertViewHas('setup', fn (array $setup) => $setup['tones'] === ['plain', 'classic', 'mono'])->assertSee("choose('plain')", false);

        $this->send(1, ['tone' => 'plain'])->assertOk();
        $this->send(2, ['tone' => null])->assertOk();
        $this->assertSame([['plain', null], ['plain', null]], $this->event->media()->get()->map(fn (Media $photo) => [$photo->tone, $photo->untoned])->all());

        // Tona yang ditetapkan oleh tuan rumah kekal satu-satunya pilihan.
        $this->event->update(['film_tone' => 'warm']);
        $this->get("$this->url/camera")->assertViewHas('setup', fn (array $setup) => $setup['tones'] === ['warm']);
    }

    public function test_the_camera_opens_on_the_day_and_late_photos_still_arrive(): void
    {
        $page = "$this->url/camera";
        $this->get("$page?m=t4")->assertOk()->assertSee('M4')->assertSee('Buka kamera')->assertCookieMissing(config('session.cookie'));
        $this->get($this->url)->assertSee("$page", false);

        $this->travel(-2)->days();
        $this->get($page)->assertOk()->assertSee('Kamera dibuka pada')->assertDontSee('Buka kamera');
        $this->send()->assertForbidden();

        $this->travelBack();
        $this->travel(3)->days();
        $this->get($page)->assertOk()->assertSee('sudah ditutup')->assertDontSee('Buka kamera');
        $this->send()->assertOk();
        $this->travel(9)->days();
        $this->send(2)->assertForbidden();

        $this->travelBack();
        $this->event->forceFill(['plan' => null])->save();
        $this->get($page)->assertNotFound();
        $this->send(3)->assertNotFound();
        $this->get($this->url)->assertDontSee('/camera', false);
    }

    public function test_guests_see_only_what_the_hosts_allow(): void
    {
        $this->send(1);
        $this->send(2, ['kind' => 'voice', 'file' => $this->sound()]);
        [$photo, $voice] = $this->event->media()->orderBy('id')->get();
        $album = "$this->url/album";
        $closed = fn () => $this->get("$album/$photo->id")->assertNotFound();

        $this->get($album)->assertOk()->assertSee('hanya dibuka kepada tuan rumah');
        $closed();

        $this->event->update(['album_view' => 'later', 'album_at' => now()->addHour()]);
        $this->get($album)->assertOk()->assertSee('Album dibuka pada');
        $closed();
        $this->travel(2)->hours();
        $this->get("$album/$photo->id")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->event->update(['album_view' => 'live']);
        $this->get($album)->assertOk()->assertSee("$album/$photo->id", false)->assertDontSee("$album/$voice->id", false);
        $this->get("$album/$voice->id")->assertNotFound();

        $photo->update(['hidden_at' => now()]);
        $this->get($album)->assertDontSee("$album/$photo->id", false);
        $closed();
        $photo->update(['hidden_at' => null]);

        // Gambar majlis lain tidak boleh dibuka melalui album ini.
        $other = Event::query()->create(['customer_id' => $this->customer->id, 'name' => 'Lain', 'type' => 'resepsi', 'card' => 'melur']);
        $theirs = $other->media()->create(['kind' => 'photo', 'disk' => 'local', 'path' => $photo->path, 'mime' => 'image/jpeg', 'size' => 1]);
        $this->get("$album/$theirs->id")->assertNotFound();

        $this->travel(100)->days();
        $closed();

        $this->travelBack();
        $this->event->update(['album_review' => true]);
        $this->send(3, phone: 'b');
        $this->assertNotNull($this->event->media()->latest('id')->first()->hidden_at);
    }

    public function test_hosts_run_the_album(): void
    {
        $this->event->rsvps()->create(['name' => 'Aina', 'reply' => 'yes', 'wish' => 'Tahniah', 'answered_at' => now()]);
        $this->send(1);
        $this->send(2, ['kind' => 'voice', 'file' => $this->sound()]);
        $photo = $this->event->media()->orderBy('id')->first();
        $this->actingAs($this->customer, 'customer');
        $home = "/events/{$this->event->id}";

        foreach (['', '?show=starred', '?show=greetings', '?show=hidden', '?show=karut'] as $tab) {
            $this->get("$home/album$tab")->assertOk();
        }
        $this->get("$home/album?show=greetings")->assertSee('Tahniah');
        $this->get($home)->assertOk()->assertSee("$home/album/$photo->id", false);
        $this->get("$home/album/$photo->id?plain=1&download=1")->assertOk()->assertDownload(sprintf('%04d-m4-faiz-asal.jpg', $photo->id));

        $this->postJson("$home/album/$photo->id", ['starred' => true])->assertOk()->assertJson(['starred' => true, 'hidden' => false]);
        $this->postJson("$home/album/$photo->id", ['hidden' => true])->assertJson(['starred' => true, 'hidden' => true]);

        foreach (['' => 3, '?only=plain' => 1, '?only=starred' => 1] as $what => $files) {
            $path = tempnam(sys_get_temp_dir(), 'zip');
            file_put_contents($path, $this->get("$home/album/all.zip$what")->assertOk()->streamedContent());
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path, ZipArchive::CHECKCONS));
            $this->assertSame($files, $zip->numFiles);
            unlink($path);
        }

        $this->deleteJson("$home/album/$photo->id")->assertOk();
        $this->assertModelMissing($photo);

        $settings = ['shots' => 20, 'film_tone' => 'classic', 'album_view' => 'later', 'album_at' => '2027-02-20T21:00', 'album_review' => 1];
        $this->post("$home/album", $settings)->assertSessionHasNoErrors();
        $this->assertSame('2027-02-20T13:00:00+00:00', $this->event->refresh()->album_at->toIso8601String());
        $this->assertSame([20, 'classic', true], [$this->event->shots, $this->event->film_tone, $this->event->album_review]);
        $this->post("$home/album", [...$settings, 'album_at' => ''])->assertSessionHasErrors('album_at');

        foreach ([0, 201, 9999, '', 'abc'] as $wrong) {
            $this->post("$home/album", [...$settings, 'shots' => $wrong])->assertSessionHasErrors('shots');
        }

        foreach ([1, 7, 200] as $own) {
            $this->post("$home/album", [...$settings, 'shots' => $own])->assertSessionHasNoErrors();
            $this->assertSame($own, $this->event->refresh()->shots);
        }

        $this->get("$home/qr-cards")->assertOk()->assertSee('M4')->assertSee('Rakan sekolah');
        $this->event->update(['floor' => null]);
        $this->get("$home/qr-cards?copies=8")->assertOk();
        $this->get("$home/try-camera")->assertOk()->assertSee('Ini cubaan');
    }

    public function test_a_host_turns_a_sideways_photo_without_losing_the_original(): void
    {
        $this->event->update(['film_tone' => 'warm']);
        $this->send()->assertOk();
        $photo = Media::query()->sole();
        $files = fn () => array_map(fn (string $path) => Storage::disk('local')->get($path), [$photo->path, $photo->thumb, $photo->untoned]);
        [$first, $paths] = [$files(), [$photo->path, $photo->thumb, $photo->untoned]];
        $url = '/ms/events/'.$this->event->id."/album/$photo->id/turn";
        $this->post($url)->assertRedirect();
        $this->assertSame($first, $files());

        $this->actingAs($this->customer, 'customer');

        foreach ([6, 3, 8] as $orientation) {
            $answer = $this->postJson($url)->assertOk();
            $photo->refresh();
            $answer->assertExactJson(['v' => $photo->turned()]);

            foreach ($files() as $n => $bytes) {
                $this->assertSame($orientation, exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes))['Orientation']);
                $this->assertSame(array_slice(getimagesizefromstring($first[$n]), 0, 2), array_slice(getimagesizefromstring($bytes), 0, 2));
            }
        }

        Storage::disk('local')->assertMissing($paths);
        $this->postJson($url)->assertOk();
        $photo->refresh();
        // Empat pusingan memulangkan fail yang sama bait demi bait.
        $this->assertSame($first, $files());
        $this->assertDatabaseCount('stray_files', 0);
        $this->assertCount(3, Storage::disk('local')->allFiles("majlis/{$this->event->id}"));
    }

    public function test_unfinished_and_deleted_files_are_cleaned_up_later(): void
    {
        $this->send(1)->assertOk();
        $this->assertDatabaseCount('stray_files', 0);
        $photo = $this->event->media()->sole();

        // Fail tertinggal daripada proses yang terputus dibuang, tetapi fail yang masih dipakai tidak.
        Storage::disk('local')->put('majlis/1/sesat.jpg', 'x');
        StrayFiles::note('local', ['majlis/1/sesat.jpg', $photo->path]);
        $this->assertSame(0, StrayFiles::clean());
        $this->travel(2)->days();
        $this->artisan('album:clean')->assertSuccessful();
        $this->travelBack();
        Storage::disk('local')->assertMissing('majlis/1/sesat.jpg');
        Storage::disk('local')->assertExists($photo->path);
        $this->assertDatabaseCount('stray_files', 0);

        // Gambar yang dipadam tidak muncul semula apabila telefon menghantarnya sekali lagi.
        $photo->delete();
        $this->assertDatabaseCount('stray_files', 0);
        $this->send(1)->assertOk();
        $this->assertSame(0, $this->event->media()->count());

        // Storan yang gagal tidak menggagalkan pemadaman, dan failnya dicatat untuk dicuba semula.
        $this->send(2)->assertOk();
        $photo = $this->event->media()->sole();
        $photo->update(['disk' => 'tiada']);
        $photo->delete();
        $this->assertModelMissing($photo);
        $this->assertDatabaseCount('stray_files', 3);
    }

    public function test_an_old_settings_tab_does_not_reopen_the_album(): void
    {
        $this->actingAs($this->customer, 'customer');
        $was = ['shots' => 3, 'film_tone' => 'choose', 'album_view' => 'live', 'album_at' => '', 'album_review' => 0];
        $this->event->update(['album_view' => 'private']);
        $this->post("/events/{$this->event->id}/album", [...$was, 'shots' => 20, 'dulu' => json_encode($was)])->assertSessionHasNoErrors();
        $this->assertSame([20, 'private'], [$this->event->refresh()->shots, $this->event->album_view]);
    }

    public function test_a_plan_without_album_days_does_not_break_the_card(): void
    {
        $this->event->forceFill(['album_days' => 0])->save();
        $this->event->update(['album_view' => 'live']);

        foreach (['', '/camera', '/album'] as $page) {
            $this->get($this->url.$page)->assertOk();
        }
    }

    public function test_photos_move_to_r2_once_it_is_connected(): void
    {
        $this->assertSame('local', Album::disk());
        config(['filesystems.disks.r2.secret' => 'rahsia']);
        $this->assertSame('local', Album::disk());
        $this->beforeApplicationDestroyed(fn () => File::delete(config('admin.settings_file')));
        app(Settings::class)->recordTest('r2', true, null);
        $this->assertSame('r2', Album::disk());

        Storage::fake('r2');
        $this->send(1)->assertOk();
        $photo = $this->event->media()->sole();
        Storage::disk('r2')->assertExists([$photo->path, $photo->untoned, $photo->thumb]);
        $this->assertSame([], Storage::disk('local')->allFiles('majlis'));
        $this->event->update(['album_view' => 'live']);
        $this->get("$this->url/album/$photo->id")->assertRedirect();
    }

    public function test_a_name_belongs_to_one_phone_per_event(): void
    {
        $ask = fn (string $name, string $phone, ?string $url = null) => $this->post(($url ?? $this->url).'/camera/name', ['name' => $name, 'device' => str_repeat($phone, 32)]);
        $this->get("$this->url/camera")->assertSee(['Ini memang nama saya', 'Sentuh skrin untuk melihat butang lain']);

        // Nama ditempah sebelum gambar pertama, tanpa mengira huruf besar dan jarak.
        $ask('Siti', 'a')->assertOk()->assertExactJson(['free' => true]);
        $ask('Siti', 'a')->assertExactJson(['free' => true]);
        $ask('  siti ', 'b')->assertExactJson(['free' => false]);
        $ask('Siti Aminah', 'b')->assertExactJson(['free' => true]);

        // Nama yang dibetulkan dilepaskan untuk tetamu lain.
        $ask('Siti Sarah', 'a')->assertExactJson(['free' => true]);
        $ask('Siti', 'c')->assertExactJson(['free' => true]);

        // Gambar memegang nama walaupun cache dikosongkan, dan kedua-dua telefon yang memakainya boleh kembali.
        $this->send(1)->assertOk();
        $this->send(1, [], 'b')->assertOk();
        cache()->flush();
        $ask('FAIZ', 'c')->assertExactJson(['free' => false]);
        $ask('Faiz', 'a')->assertExactJson(['free' => true]);
        $ask('Faiz', 'b')->assertExactJson(['free' => true]);

        // Acara lain mempunyai tetamunya sendiri.
        $other = Event::query()->create(['customer_id' => $this->customer->id, 'name' => 'Lain', 'type' => 'walimatulurus', 'card' => 'mawar-senja', 'starts_at' => $this->event->starts_at, 'shots' => 3]);
        $other->forceFill(['active' => true, 'plan' => 'basic', 'album_days' => 90])->save();
        $ask('Faiz', 'c', "/k/$other->slug")->assertExactJson(['free' => true]);

        $ask('', 'c')->assertStatus(422);
        $this->post("$this->url/camera/name", ['name' => 'Ali', 'device' => 'pendek'])->assertStatus(422);
        $this->event->forceFill(['camera_closed_at' => now()])->save();
        $ask('Ali', 'c')->assertForbidden();
    }
}
