<?php

namespace Tests\Feature;

use App\Support\CardCatalog;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

class CardShopTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_every_card_folder_is_valid_and_has_its_own_code(): void
    {
        $cards = app(CardCatalog::class)->all();

        $this->assertCount(count(File::directories(public_path('koleksi-kad'))), $cards);
        $this->assertCount($cards->count(), $cards->pluck('code')->unique());
        $this->assertSame([], array_diff([...config('site.card_designs'), ...config('site.card_showcase'), ...config('site.card_picks')], $cards->keys()->all()));
    }

    public function test_catalogue_lists_every_card_in_each_language(): void
    {
        foreach (['ms' => '', 'en' => '/en', 'zh' => '/zh'] as $locale => $prefix) {
            $page = $this->get("$prefix/kad-digital")->assertOk();

            foreach (app(CardCatalog::class)->all() as $slug => $card) {
                $page->assertSee($card['names'][$locale])->assertSee(url("$prefix/kad-digital/$slug"), false);
            }
        }
    }

    public function test_every_card_has_a_page_and_an_order_summary(): void
    {
        foreach (app(CardCatalog::class)->all() as $slug => $card) {
            $this->get("/kad-digital/$slug")->assertOk()->assertSee([$card['names']['ms'], $card['code'], "RM{$card['price']}"])
                ->assertSee('hreflang="en" href="'.url("/en/kad-digital/$slug").'"', false);
            $this->get("/en/kad-digital/$slug/tempah")->assertOk()->assertSee('Fill in your card')
                ->assertSee('name="robots" content="noindex"', false);
        }
    }

    public function test_no_translation_key_leaks_into_the_shop(): void
    {
        $keys = array_keys(json_decode(file_get_contents(lang_path('ms.json')), true));

        foreach (['', '/en', '/zh'] as $prefix) {
            foreach (['kad-digital', 'kad-digital/songket', 'kad-digital/songket/tempah'] as $page) {
                $text = strip_tags(preg_replace('#<(script|style)\b.*?</\1>#s', '', $this->get("$prefix/$page")->getContent()));

                foreach ($keys as $key) {
                    $this->assertStringNotContainsString($key, $text);
                }
            }
        }
    }

    public function test_every_occasion_in_the_menu_has_cards_and_its_own_text(): void
    {
        $catalog = app(CardCatalog::class);
        $home = $this->get('/')->assertOk();

        foreach ($catalog->occasions() as $occasion => $event) {
            $home->assertSee('/kad-digital?majlis='.$occasion, false);
            $this->assertArrayHasKey($event, config('site.events'));

            $cards = $catalog->all()->filter(fn (array $card) => isset($catalog->faces($card)[$occasion]));
            $this->assertGreaterThanOrEqual(3, $cards->count(), "Terlalu sedikit kad untuk $occasion");
        }

        $songket = $catalog->find('songket');
        $this->assertSame('Khatam Quran', $catalog->faces($songket)['khatam-quran']['kind']);
        $this->assertArrayNotHasKey('hari-jadi', $catalog->faces($songket));
        $this->assertSame("Wei Jian\n&\nXin Yi", $catalog->faces($catalog->find('merah-bahagia'))['resepsi']['name']);
    }

    public function test_help_button_offers_whatsapp_and_a_ticket(): void
    {
        $this->get('/kad-digital')->assertSee(['WhatsApp', 'Hantar tiket'])->assertSee(url('/tiket'), false)->assertDontSee('wa.me');
        $this->get('/tiket')->assertOk();

        config(['site.whatsapp' => '60123456789']);
        $this->get('/kad-digital')->assertSee('https://wa.me/60123456789', false);
    }

    public function test_unknown_card_is_not_found(): void
    {
        $this->get('/kad-digital/tiada')->assertNotFound();
        $this->get('/kad-digital/tiada/tempah')->assertNotFound();
    }

    public function test_animated_card_shows_its_layers_and_falls_back_to_the_still_artwork(): void
    {
        $this->get('/kad-digital/mawar-senja')->assertOk()->assertSee('gerak-lapisan', false)->assertSee('koleksi-kad/mawar-senja/gerak/latar.webp', false);

        foreach (File::glob(public_path('koleksi-kad/*/gerak/gerak.json')) as $file) {
            $motion = File::json($file);
            $images = [...array_filter([$motion['latar'] ?? null]), ...($motion['jatuh']['fail'] ?? []), ...collect($motion['bahan'])->pluck('fail')->flatten()];

            foreach ($images as $image) {
                $this->assertFileExists(dirname($file)."/$image");
            }

            $this->assertNotNull(app(CardCatalog::class)->find(basename(dirname($file, 2)))['motion']);
        }

        Exceptions::fake();
        $path = sys_get_temp_dir().'/koleksi-kad-'.uniqid();
        File::copyDirectory(public_path('koleksi-kad/mawar-senja'), "$path/mawar-senja");
        File::copy(public_path('koleksi-kad/tema.json'), "$path/tema.json");
        File::put("$path/mawar-senja/gerak/gerak.json", '{}');
        $this->app->instance(CardCatalog::class, new CardCatalog($path));

        $this->assertNull(app(CardCatalog::class)->find('mawar-senja')['motion']);
        Exceptions::assertReported(RuntimeException::class);

        File::deleteDirectory($path);
    }

    public function test_adding_a_folder_adds_a_card_and_a_broken_folder_is_skipped(): void
    {
        Exceptions::fake();
        $path = sys_get_temp_dir().'/koleksi-kad-'.uniqid();
        File::copyDirectory(public_path('koleksi-kad/songket'), "$path/kad-baharu");
        File::copyDirectory(public_path('koleksi-kad/songket'), "$path/kad-rosak");
        File::copy(public_path('koleksi-kad/tema.json'), "$path/tema.json");
        File::put("$path/kad-rosak/kad.json", '{"kod": "X"}');
        $this->app->instance(CardCatalog::class, new CardCatalog($path));

        $this->get('/kad-digital/kad-baharu')->assertOk()->assertSee('Songket');
        $this->get('/kad-digital/kad-rosak')->assertNotFound();
        Exceptions::assertReported(fn (RuntimeException $error) => str_contains($error->getMessage(), 'kad-rosak'));

        File::deleteDirectory($path);
    }
}
