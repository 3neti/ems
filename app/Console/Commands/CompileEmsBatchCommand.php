<?php

namespace App\Console\Commands;

use App\Ems\Contracts\BatchCompiler;
use Illuminate\Console\Command;

final class CompileEmsBatchCommand extends Command
{
    protected $signature = 'ems:precinct:compile-batch {precinct-list : Text file with one precinct ID per line}';

    protected $description = 'Compile a deterministic batch of EMS precinct packages.';

    public function handle(BatchCompiler $batch): int
    {
        $path = (string) $this->argument('precinct-list');
        if (! is_file($path)) {
            $this->error("Precinct list does not exist: {$path}");

            return self::FAILURE;
        }
        $result = $batch->execute(array_values(array_filter(array_map('trim', file($path, FILE_IGNORE_NEW_LINES) ?: []))));
        $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $result['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
