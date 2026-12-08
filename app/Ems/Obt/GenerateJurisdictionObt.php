<?php

namespace App\Ems\Obt;

use App\Ems\Contracts\BallotDesignApplier;
use LBHurtado\BallotPdf\Contracts\ObtRenderer;
use LBHurtado\BallotPdf\Support\CanonicalJson;

final readonly class GenerateJurisdictionObt
{
    public function __construct(private ObtRenderer $renderer, private BallotDesignApplier $designs) {}

    /** Publishes a review bundle only; never approves or commissions it. */
    public function execute(ResolvedObtStyle $style, string $directory, array $reviewFiles = [], ?RenderFullFaceReviewedDemo $fullFace = null): array
    {
        if ($fullFace === null) {
            $style = $this->designs->execute($style);
        }
        foreach ($reviewFiles as $name => $bytes) {
            if (! in_array($name, ['source.json', 'review-request.json'], true) || ! is_string($bytes)) {
                throw new \InvalidArgumentException('Unsupported review artifact.');
            }
        }
        if (file_exists($directory)) {
            throw new \RuntimeException('OBT output directory already exists.');
        }
        $rendered = ($fullFace ?? $this->renderer)->render($style->definition);
        $design = $fullFace === null ? $style->definition->design->identity() : (new GenerateReferenceBallotDemo)->choice();
        if (($rendered->mapping['bdt'] ?? null) !== $design) {
            throw new \RuntimeException('Rendered BDT identity does not match the selected design.');
        }
        if (($rendered->mapping['election_id'] ?? null) !== $style->definition->electionId
            || ($rendered->mapping['ballot_style_id'] ?? null) !== $style->definition->styleId
            || ($rendered->mapping['profile'] ?? null) !== ($fullFace === null ? 'obt-acroform-a4.v1' : RenderFullFaceReviewedDemo::PROFILE)) {
            throw new \RuntimeException('Rendered mapping context differs from resolved ballot context.');
        }
        $expected = [];
        foreach ($style->definition->contests as $contest) {
            foreach ($contest['candidates'] as $candidate) {
                $expected[] = [$contest['contest_id'], $candidate['code']];
            }
        }
        $actual = array_map(static fn ($field) => [$field['contest_id'], $field['candidate_code']], $rendered->mapping['fields'] ?? []);
        if ($actual !== $expected || count(array_unique(array_column($rendered->mapping['fields'], 'field_name'))) !== count($expected)) {
            throw new \RuntimeException('Rendered field mapping differs from resolved ballot content.');
        }
        $manifest = ['schema_version' => 'ems-obt-review.v1', 'status' => 'generated_review_required', 'ballot_style_id' => $style->definition->styleId, 'demonstration' => $style->definition->demonstration, 'inputs' => $style->evidence, 'obt_sha256' => $rendered->pdfHash(), 'mapping_sha256' => $rendered->mappingHash()];
        $manifest['bdt'] = $design;
        if ($fullFace !== null) {
            $manifest['profile'] = RenderFullFaceReviewedDemo::PROFILE;
        }
        $parent = dirname($directory);
        if (! is_dir($parent) && ! mkdir($parent, 0770, true)) {
            throw new \RuntimeException('Cannot create OBT output parent.');
        }
        // A sibling staging directory keeps incomplete bundles out of the published path.
        $temporary = $directory.'.staging-'.bin2hex(random_bytes(6));
        if (! mkdir($temporary, 0700)) {
            throw new \RuntimeException('Cannot stage OBT bundle.');
        }
        $lock = fopen($parent.'/.obt-publish.lock', 'c');
        try {
            if (! $lock || ! flock($lock, LOCK_EX)) {
                throw new \RuntimeException('Cannot lock OBT publication.');
            }
            foreach (['obt.pdf' => $rendered->pdf, 'mapping.json' => CanonicalJson::encode($rendered->mapping), 'style.json' => CanonicalJson::encode($style->definition->toArray()), 'manifest.json' => CanonicalJson::encode($manifest)] + $reviewFiles as $name => $bytes) {
                if (file_put_contents($temporary.'/'.$name, $bytes) !== strlen($bytes)) {
                    throw new \RuntimeException('Incomplete OBT artifact write.');
                }
            }
            if (file_exists($directory) || ! rename($temporary, $directory)) {
                throw new \RuntimeException('OBT output already exists or publication failed.');
            }
        } finally {
            if (is_resource($lock)) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
            if (is_dir($temporary)) {
                foreach (glob($temporary.'/*') ?: [] as $file) {
                    unlink($file);
                }
                rmdir($temporary);
            }
        }

        return $manifest;
    }
}
