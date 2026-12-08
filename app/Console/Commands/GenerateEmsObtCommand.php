<?php

namespace App\Console\Commands;

use App\Ems\Contracts\ElectionSourceVerifier;
use App\Ems\Contracts\JurisdictionStyleResolver;
use App\Ems\Obt\GenerateJurisdictionObt;
use Illuminate\Console\Command;
use LBHurtado\ElectionRules\Application\LoadJurisdictionConfiguration;

final class GenerateEmsObtCommand extends Command
{
    protected $signature = 'ems:obt:generate {cluster} {source : Jurisdiction configuration JSON} {output : New output directory} {--sha256=} {--reference=} {--source-version=} {--label=} {--source-status=reviewed_demo} {--demo}';

    protected $description = 'Generate an unapproved OBT review bundle from explicit jurisdiction assignments.';

    public function handle(ElectionSourceVerifier $verify, JurisdictionStyleResolver $resolver, GenerateJurisdictionObt $generate): int
    {
        try {
            $path = (string) $this->argument('source');
            if (! is_file($path)) {
                throw new \RuntimeException('Jurisdiction source file does not exist.');
            }
            $configuration = (new LoadJurisdictionConfiguration)->fromJson(
                file_get_contents($path), (string) $this->option('sha256'),
                (string) $this->option('reference'), (string) $this->option('source-version'),
                (string) $this->option('source-status'),
            );
            $inputs = $verify->sources();
            $style = $resolver->resolve($inputs->pop, $inputs->candidates, $configuration, (string) $this->argument('cluster'), (string) $this->option('label'), (bool) $this->option('demo'));
            $manifest = $generate->execute($style, (string) $this->argument('output'));
            $this->line(json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
