<?php

namespace App\Console\Commands;

use App\Ems\Contracts\ElectionInputVerifier;
use Illuminate\Console\Command;

final class VerifyEmsInputsCommand extends Command
{
    protected $signature = 'ems:inputs:verify {election?}';

    protected $description = 'Verify mounted EMS election inputs.';

    public function handle(ElectionInputVerifier $verify): int
    {
        try {
            $inputs = $verify->execute($this->argument('election'));
            $this->info('EMS inputs verified.');
            $this->line(json_encode($inputs->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
