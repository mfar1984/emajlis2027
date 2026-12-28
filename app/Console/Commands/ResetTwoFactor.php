<?php

namespace App\Console\Commands;

use App\Models\Staff;
use App\Support\Audit;
use App\Support\TwoFactor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('admin:reset-2fa {email : E-mel log masuk staf}')]
#[Description('Matikan pengesahan dua langkah seorang staf yang kehilangan telefon dan kod pemulihannya')]
class ResetTwoFactor extends Command
{
    public function handle(): int
    {
        $staff = Staff::query()->where('email', Str::lower($this->argument('email')))->first();

        if (! $staff) {
            $this->components->error('Tiada staf dengan e-mel itu.');

            return self::FAILURE;
        }

        if (! $staff->hasTwoFactor()) {
            $this->components->info('Pengesahan dua langkah akaun ini memang tidak dihidupkan.');

            return self::SUCCESS;
        }

        TwoFactor::disable($staff);
        Audit::security('two_factor_reset', $staff->name);
        $this->components->info('Pengesahan dua langkah dimatikan. Log masuk dengan kata laluan sahaja, kemudian hidupkannya semula dalam My account.');

        return self::SUCCESS;
    }
}
