<?php

namespace App\Ems\Obt;

use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

final class GenerateReferenceBallotDemo
{
    public const CASE_ID = 'SANTA-TERESITA-SINIPIAN-10270021';

    public const DESIGN_SHA256 = 'f7c2c9d74c1fb54ee6305fdd4aa7d2880d4c35b8d3d6ee666533dd00f0c9dfb6';

    private const INPUT_MANIFEST_SHA256 = 'd7df9af95fef6d568b267676e6499e17ec411bd5b12b3ac0d4812b656a6bb708';

    public function choice(): array
    {
        return ['id' => 'BDT-2025-NATIONAL-ELECTIONS (full-face demo)', 'version' => '1.0.0', 'sha256' => self::DESIGN_SHA256];
    }

    public function generate(string $revisionId, array $reference): string
    {
        $bundle = $reference['bundle'] ?? (string) config('ems.reference_demo.bundle');
        $case = $reference['case_id'] ?? self::CASE_ID;
        if (! is_file($bundle.'/artifact-hashes.json') || hash_file('sha256', $bundle.'/artifact-hashes.json') !== self::INPUT_MANIFEST_SHA256) {
            throw new RuntimeException('The verified reference design and dataset are not mounted.');
        }
        if (hash_file('sha256', $reference['path']) !== $reference['sha256']) {
            throw new RuntimeException('The reference PDF does not match its expected hash.');
        }

        $run = (string) Str::uuid();
        $directory = $this->directory($revisionId, $run);
        $staging = $directory.'.staging';
        $environment = ['PYTHONDONTWRITEBYTECODE' => '1'];
        if ($path = config('ems.reference_demo.tool_path')) {
            $environment['PATH'] = $path;
        }
        $process = new Process([
            (string) config('ems.reference_demo.python'), (string) config('ems.reference_demo.runner'),
            '--bundle', $bundle, '--output', $staging, '--case', $case,
        ], env: $environment);
        $process->setTimeout(45);
        if (! $process->run() && $this->matches($staging, $reference['sha256'], $case) && rename($staging, $directory)) {
            return $run;
        }

        throw new RuntimeException('Full-face generation or reference comparison failed. No preview was published.');
    }

    public function pdf(string $revisionId, string $run, string $referenceHash, string $case = self::CASE_ID): ?string
    {
        if (! Str::isUuid($run)) {
            return null;
        }
        $directory = $this->directory($revisionId, $run);
        $bytes = @file_get_contents($this->pdfPath($directory, $case));

        return is_string($bytes) && hash('sha256', $bytes) === $referenceHash ? $bytes : null;
    }

    public function page(string $revisionId, string $run, int $page, string $case = self::CASE_ID): string
    {
        return $this->directory($revisionId, $run).'/previews/'.$case.'-'.$page.'.png';
    }

    private function matches(string $directory, string $referenceHash, string $case): bool
    {
        $pdf = $this->pdfPath($directory, $case);

        return is_file($pdf) && hash_file('sha256', $pdf) === $referenceHash;
    }

    private function pdfPath(string $directory, string $case): string
    {
        return $directory.'/OBT-'.$case.'-DEMO.pdf';
    }

    private function directory(string $revisionId, string $run): string
    {
        return rtrim((string) config('ems.reference_demo.run_root', storage_path('app/ems/reference-demo-runs')), '/').'/'.$revisionId.'/'.$run;
    }

    public function mapping(string $revisionId, string $run, string $case = self::CASE_ID): array
    {
        return json_decode(file_get_contents($this->directory($revisionId, $run).'/'.$case.'-mapping.json'), true, 512, JSON_THROW_ON_ERROR);
    }
}
