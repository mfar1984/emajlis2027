<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Support\ScreenDecor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Susun latar dan logo skrin dewan. Setiap perubahan terus disimpan, dan skrin yang sedang dibuka mengikutnya dalam beberapa saat.
 */
class ScreenDesignController extends Controller
{
    /** Rangka halaman di sekeliling penyunting. */
    protected const FRAME = 'customer.dash';

    public function edit(Event $event): View|RedirectResponse
    {
        if (! $event->hall_display || ! $event->plan) {
            return redirect()->to($this->back($event));
        }

        return view('customer.screen-design', ['event' => $event, 'frame' => static::FRAME, 'urls' => $this->urls($event), 'back' => $this->back($event), 'decor' => ScreenDecor::of($event)]);
    }

    public function update(Request $request, Event $event): JsonResponse
    {
        abort_unless($event->hall_display && $event->plan, 403);
        $data = $request->validate(ScreenDecor::rules(), ['back_file' => __('urus.error.image'), 'logo_file' => __('urus.error.image')]);

        if (! ScreenDecor::save($event, $data)) {
            throw ValidationException::withMessages(['logo_file' => __('hias.full', ['n' => ScreenDecor::LOGOS])]);
        }

        return response()->json(['decor' => ScreenDecor::of($event)]);
    }

    public function file(Event $event, string $file): BinaryFileResponse
    {
        return ScreenDecor::response($event, $file);
    }

    protected function back(Event $event): string
    {
        return lroute('urus.skrin', ['event' => $event]);
    }

    /**
     * @return array{save: string, file: string, preview: string}
     */
    protected function urls(Event $event): array
    {
        return ['save' => lroute('urus.skrin.reka', ['event' => $event]), 'file' => lroute('urus.skrin.fail', ['event' => $event, 'file' => ':id']), 'preview' => lroute('urus.skrin.cuba', ['event' => $event])];
    }
}
