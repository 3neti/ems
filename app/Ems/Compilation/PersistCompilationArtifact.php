<?php

namespace App\Ems\Compilation;

use App\Ems\Contracts\CompilationStore;
use App\Ems\Inputs\VerifiedElectionInputs;
use Illuminate\Support\Facades\File;
use RuntimeException;

final class PersistCompilationArtifact implements CompilationStore
{
    public function execute(VerifiedElectionInputs $inputs, string $precinctId, array $package): CompilationArtifact
    {
        $manifest = ['schema_version' => 'ems-compilation.v1', 'precinct_id' => $precinctId, 'inputs' => $inputs->toArray(), 'package_sha256' => hash('sha256', json_encode($package, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)), 'status' => 'prepared'];
        $hash = hash('sha256', json_encode($manifest, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $directory = rtrim((string) config('ems.output_root'), '/').'/'.$inputs->electionId.'/compilations/'.$hash;
        $packagePath = $directory.'/precinct-packages/'.$precinctId.'.json';
        if (File::exists($directory)) {
            $existing = File::get($packagePath);
            if ($existing !== json_encode($package, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) {
                throw new RuntimeException('Compilation identity exists with different content.');
            }

            return new CompilationArtifact($hash, $directory, $package, $manifest);
        }
        File::makeDirectory($directory.'/precinct-packages', 0770, true);
        File::put($packagePath, json_encode($package, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), true);
        File::put($directory.'/input-manifest.json', json_encode($inputs->toArray(), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL, true);
        File::put($directory.'/compilation-report.json', json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL, true);

        return new CompilationArtifact($hash, $directory, $package, $manifest);
    }
}
