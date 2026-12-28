<?php

namespace App\Console\Commands;

use App\Models\BlockedAddress;
use App\Support\Audit;
use App\Support\Firewall;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('firewall:open {ip? : Alamat yang mahu dibuka. Kosongkan untuk membuka semuanya}')]
#[Description('Buka alamat IP yang disekat, jika anda sendiri tidak dapat membuka panel')]
class OpenAddress extends Command
{
    public function handle(Firewall $firewall): int
    {
        $ip = $this->argument('ip');
        $blocked = $ip ? BlockedAddress::query()->where('address', Firewall::address($ip))->first() : null;

        if ($ip && ! $blocked) {
            $this->components->error('Alamat itu tidak disekat.');

            return self::FAILURE;
        }

        $blocked ? $firewall->open($blocked) : $firewall->openAll();
        Audit::security('address_opened', $blocked?->address ?? '*');
        $this->components->info($blocked ? "$blocked->address dibuka." : 'Semua sekatan dibuka.');

        return self::SUCCESS;
    }
}
