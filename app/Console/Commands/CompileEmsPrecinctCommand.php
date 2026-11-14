<?php

namespace App\Console\Commands;

use App\Ems\Compilation\CompilePrecinctPackage;
use Illuminate\Console\Command;

final class CompileEmsPrecinctCommand extends Command
{
    protected $signature = 'ems:precinct:compile {precinct} {--ballot-style=}';
    protected $description = 'Compile one verified EMS precinct package.';

    public function handle(CompilePrecinctPackage $compile): int
    {
        try {
            $artifact = $compile->execute((string) $this->argument('precinct'), $this->option('ballot-style') ?: null);
            $this->info("Precinct compiled: {$artifact->compilationHash}");
            $this->line($artifact->directory);
            return self::SUCCESS;
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        }
    }
}
