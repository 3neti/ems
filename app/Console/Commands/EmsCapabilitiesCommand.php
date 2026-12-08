<?php

namespace App\Console\Commands;

use App\Ems\Contracts\ActionCapabilities;
use Illuminate\Console\Command;

final class EmsCapabilitiesCommand extends Command
{
    protected $signature = 'ems:capabilities {--json : Emit the machine-readable capability catalog}';

    protected $description = 'Report implemented EMS operations and explicit limitations.';

    public function handle(ActionCapabilities $capabilities): int
    {
        $rows = array_map(static fn ($item) => $item->toArray(), $capabilities->all());
        if ($this->option('json')) {
            $this->line(json_encode(['schema_version' => 'ems-capabilities.v1', 'actions' => $rows], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->table(['Action', 'Status', 'Operations', 'Limitations'], array_map(static fn ($row) => [$row['id'], $row['status'], implode(', ', $row['operations']) ?: 'None', $row['limitation']], $rows));
        }

        return self::SUCCESS;
    }
}
