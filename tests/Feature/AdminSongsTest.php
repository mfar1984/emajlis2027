<?php

namespace Tests\Feature;

use App\Models\Song;
use App\Models\SongCategory;
use App\Models\SongLicence;
use App\Models\Staff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminSongsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->actingAs(Staff::factory()->administrator()->create(), 'staff');
    }

    private function data(array $changes = []): array
    {
        return [
            'title' => 'Senja di Taman', 'style' => 'Piano', 'song_category_id' => SongCategory::query()->value('id'), 'song_licence_id' => null,
            'seconds' => 192, 'published' => false, 'audio' => UploadedFile::fake()->create('senja.mp3', 900, 'audio/mpeg'), ...$changes,
        ];
    }

    public function test_a_song_needs_a_valid_licence_before_buyers_can_choose_it(): void
    {
        $this->post('http://portal.localhost/songs', $this->data())->assertSessionHasNoErrors();
        $song = Song::query()->sole();
        Storage::disk('local')->assertExists($song->path);

        $edit = fn (array $changes) => $this->post("http://portal.localhost/songs/$song->id", $this->data(['audio' => null, 'published' => true, ...$changes]));
        $edit([])->assertSessionHasErrors('song_licence_id');

        $ended = SongLicence::query()->create(['name' => 'Lama', 'expires_on' => '2020-01-01']);
        $edit(['song_licence_id' => $ended->id])->assertSessionHasErrors('song_licence_id');

        $this->travelTo('2027-06-30 20:00:00');
        $valid = SongLicence::query()->create(['name' => 'Pustaka', 'expires_on' => '2027-07-01']);
        $edit(['song_licence_id' => $valid->id])->assertSessionHasNoErrors();
        $this->assertSame(1, Song::query()->available()->count());

        // Tamat pada tengah malam waktu Malaysia, bukan UTC.
        $this->travelTo('2027-07-01 16:30:00');
        $this->assertSame(0, Song::query()->available()->count());
    }

    public function test_audio_is_private_and_removed_with_the_song(): void
    {
        $this->post('http://portal.localhost/songs', $this->data());
        $song = Song::query()->sole();
        $old = $song->path;
        $this->get("http://portal.localhost/songs/$song->id/audio")->assertOk();

        $this->post("http://portal.localhost/songs/$song->id", $this->data(['audio' => UploadedFile::fake()->create('baru.m4a', 900, 'audio/mp4')]))->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($old);

        auth('staff')->logout();
        $this->get("http://portal.localhost/songs/$song->id/audio")->assertRedirect('http://portal.localhost/login');

        $this->actingAs(Staff::factory()->administrator()->create(), 'staff');
        $this->delete("http://portal.localhost/songs/$song->id")->assertSessionHasNoErrors();
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_other_files_are_refused(): void
    {
        // Bukan fail tiruan, supaya jenisnya dibaca daripada isinya.
        $path = tempnam(sys_get_temp_dir(), 'lagu');
        file_put_contents($path, '<?php echo 1;');
        $this->post('http://portal.localhost/songs', $this->data(['audio' => new UploadedFile($path, 'lagu.mp3', 'audio/mpeg', null, true)]))->assertSessionHasErrors('audio');
        $this->post('http://portal.localhost/songs', $this->data(['audio' => UploadedFile::fake()->create('lagu.php', 10, 'audio/mpeg')]))->assertSessionHasErrors('audio');
    }

    public function test_categories_and_licences_in_use_cannot_be_deleted(): void
    {
        $this->post('http://portal.localhost/songs/licences', ['name' => 'Rakaman sendiri', 'holder' => null, 'reference' => null, 'expires_on' => null])->assertSessionHasNoErrors();
        $licence = SongLicence::query()->sole();
        $this->put("http://portal.localhost/songs/licences/$licence->id", ['name' => 'Rakaman sendiri', 'holder' => null, 'reference' => 'INV-1', 'expires_on' => '2027-12-31'])->assertSessionHasNoErrors();
        $this->post('http://portal.localhost/songs', $this->data(['song_licence_id' => $licence->id, 'published' => true]))->assertSessionHasNoErrors();
        $song = Song::query()->sole();

        $this->delete("http://portal.localhost/songs/licences/$licence->id")->assertSessionHasErrors('record');
        $this->delete("http://portal.localhost/songs/categories/$song->song_category_id")->assertSessionHasErrors('record');
        $song->delete();
        $this->delete("http://portal.localhost/songs/licences/$licence->id")->assertSessionHasNoErrors();
        $this->delete("http://portal.localhost/songs/categories/$song->song_category_id")->assertSessionHasNoErrors();

        foreach (['songs', 'categories', 'licences'] as $tab) {
            $this->get("http://portal.localhost/songs?tab=$tab")->assertOk();
        }
    }

    public function test_viewing_does_not_allow_changing(): void
    {
        $this->actingAs(Staff::factory()->can(['songs.view'])->create(), 'staff');
        $this->get('http://portal.localhost/songs')->assertOk();
        $this->post('http://portal.localhost/songs', $this->data())->assertForbidden();
        $this->post('http://portal.localhost/songs/categories', [])->assertForbidden();
        $this->post('http://portal.localhost/songs/licences', [])->assertForbidden();
    }
}
