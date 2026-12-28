<?php

namespace App\Http\Middleware;

use App\Support\Firewall;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pintu pertama bagi setiap permintaan, di laman awam dan panel: alamat yang disekat berhenti di sini,
 * dan percubaan menggodam dikenali untuk dikira.
 */
class Guard
{
    /** Alamat yang tidak pernah wujud di sini. Hanya pengimbas yang mencari laman lain membukanya. */
    private const TRAPS = '~(^|/)(\.(env|git|svn|hg|aws|ssh|htpasswd|vscode|DS_Store)\b|wp-(admin|login|config|includes|content|json)\b|phpmyadmin|phpinfo|vendor/phpunit|cgi-bin/)|^(wordpress|xmlrpc|pma|adminer|actuator|telescope|_ignition)(/|\.php|$)|\.(php\d?|aspx?|jsp|cgi|sql|bak)$~i';

    /**
     * Corak yang tidak ditulis oleh pelanggan biasa. Ucapan seperti "select your table" atau "<3" tidak sepadan.
     */
    private const INJECTIONS = [
        '~\bunion\s+(all\s+)?select\b~i',
        '~[\'"]\s*(or|and)\s+[\'"]?\w+[\'"]?\s*(=|like\b)~i',
        '~;\s*(drop|truncate|alter)\s+(table|database)\b~i',
        '~\b(sleep|benchmark|pg_sleep|extractvalue|updatexml)\(\s*[\'"\d(]~i',
        '~\binformation_schema\b|\bwaitfor\s+delay\b|\bxp_cmdshell\b~i',
        '~<\s*script\b|<[^>]{1,200}\bon(error|load|click|mouseover|focus|toggle)\s*=|^\s*javascript:~i',
        '~\.\./\.\./|/etc/passwd\b|php://(input|filter)|\$\{jndi:~i',
    ];

    /** Kata laluan boleh mengandungi apa-apa aksara, dan tidak patut disalin ke log. */
    private const PRIVATE = ['password', 'password_confirmation', 'current_password', 'secret', 'token', '_token', 'public_key'];

    private const MOST_FIELDS = 300;

    public function __construct(private readonly Firewall $firewall) {}

    public function handle(Request $request, Closure $next): Response
    {
        // CHIP disahkan dengan tandatangan, dan bayaran tidak boleh terhenti kerana alamatnya.
        if ($request->is('chip/webhook', 'up')) {
            return $next($request);
        }

        if ($this->firewall->blocks($request->ip())) {
            return response()->view('errors.blocked', [], 403, ['Cache-Control' => 'no-store']);
        }

        if (preg_match(self::TRAPS, $request->path())) {
            $this->firewall->record($request, Firewall::PROBE, [$this->detail('path', '/'.$request->path())]);

            return response('', 404, ['Cache-Control' => 'no-store']);
        }

        $found = $this->injection($request);
        $response = $next($request);

        // Staf yang sudah log masuk mungkin memang menulis tentang kod, contohnya semasa membalas tiket.
        if ($found && ! Auth::guard('staff')->hasUser()) {
            $this->firewall->record($request, Firewall::INJECTION, [$this->detail('path', '/'.$request->path()), $this->detail('typed', $found)]);
        }

        return $response;
    }

    private function injection(Request $request): ?string
    {
        $texts = [rawurldecode($request->path())];
        $input = $request->all();
        array_walk_recursive($input, function (mixed $value, int|string $key) use (&$texts) {
            if (is_string($value) && ! in_array($key, self::PRIVATE, true) && count($texts) < self::MOST_FIELDS) {
                $texts[] = substr($value, 0, 4000);
            }
        });

        foreach ($texts as $text) {
            foreach (self::INJECTIONS as $pattern) {
                if (preg_match($pattern, $text)) {
                    return $text;
                }
            }
        }

        return null;
    }

    /**
     * @return array{field: string, old: null, new: string}
     */
    private function detail(string $field, string $text): array
    {
        return ['field' => $field, 'old' => null, 'new' => Str::limit(mb_scrub($text), 160)];
    }
}
