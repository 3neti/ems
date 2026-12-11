<?php

namespace App\Ems\Obt;

use App\Ems\Authoring\AuthoringStore;
use App\Ems\Contracts\BallotDesignApplier;
use App\Ems\Contracts\ElectionSourceVerifier;
use App\Ems\Contracts\JurisdictionStyleResolver;
use App\Ems\Inputs\VerifiedElectionInputs;
use App\Ems\Inputs\VerifiedElectionSources;
use LBHurtado\BallotPdf\Domain\Obt\BallotDesignTemplate;
use LBHurtado\BallotPdf\Domain\Obt\ObtDefinition;
use LBHurtado\BallotPdf\Support\CanonicalJson;
use LBHurtado\ElectionRules\Application\LoadJurisdictionConfiguration;
use RuntimeException;

final readonly class ReviewObtWorkflow
{
    private const FILES = ['obt.pdf', 'mapping.json', 'style.json', 'manifest.json', 'source.json', 'review-request.json'];

    public function __construct(private ElectionSourceVerifier $sources, private JurisdictionStyleResolver $resolver, private GenerateJurisdictionObt $generator, private BallotDesignApplier $designs) {}

    public function sourceIds(): array
    {
        $ids = array_map('basename', glob(config('ems.electoral_source_root').'/*', GLOB_ONLYDIR) ?: []);
        sort($ids, SORT_STRING);

        return array_values(array_filter($ids, fn ($id) => preg_match('/\A[a-zA-Z0-9_-]+\z/', $id)));
    }

    public function generate(string $sourceId, string $cluster, string $label): string
    {
        if (! in_array($sourceId, $this->sourceIds(), true)) {
            throw new RuntimeException('Select a mounted electoral source.');
        }
        $root = config('ems.electoral_source_root').'/'.$sourceId;
        $source = $this->bytes($root.'/source.json');
        $review = $this->json($root.'/review.json');

        return $this->generateReviewedSource($source, $review, $cluster, $label);
    }

    public function generateReviewedSource(string $source, array $review, string $cluster, string $label, ?array $binding = null, ?string $id = null, ?string $electionTitle = null, ?BallotDesignTemplate $design = null, bool $fullFaceDemo = false): string
    {
        foreach (['reference', 'version', 'sha256', 'reviewer', 'review_reference'] as $field) {
            if (! is_string($review[$field] ?? null) || trim($review[$field]) === '') {
                throw new RuntimeException('Source review is incomplete: '.$field);
            }
        }
        if (! in_array($review['status'] ?? null, ['approved', 'reviewed_demo'], true)) {
            throw new RuntimeException('Source must have an explicit reviewed status.');
        }
        if ($binding !== null) {
            app(AuthoringStore::class)->assertBinding($binding, true);
        }
        $inputs = $this->sources->sources(inputSet: $binding['dependencies']['input_set'] ?? null);
        $request = ['cluster_id' => $cluster, 'label' => $label, 'source_review' => $review, 'rules_sha256' => $inputs->rules->hash()];
        if ($electionTitle !== null) {
            if (trim($electionTitle) === '') {
                throw new RuntimeException('Election title must not be blank.');
            }
            $request['election_title'] = $electionTitle;
        }
        if ($binding !== null) {
            $request['authoring'] = $binding;
        }
        $style = $this->resolve($source, $request, $inputs);
        if ($design !== null) {
            $request['bdt'] = $design->identity();
            $style = $this->designs->execute($style, $design);
        }
        $id ??= bin2hex(random_bytes(32));
        $renderer = null;
        if ($fullFaceDemo) {
            RenderFullFaceReviewedDemo::assertScope($style->definition, $cluster);
            $reference = config('ems.reference_ballot_faces.2025NLE.'.$cluster);
            if ($binding === null || $design !== null || ! isset($reference['input_set'])
                || $inputs->inputSet !== $reference['input_set']) {
                throw new RuntimeException('Full-face approval requires a named historical revision and the registered design.');
            }
            $request['profile'] = RenderFullFaceReviewedDemo::PROFILE;
            $renderer = new RenderFullFaceReviewedDemo(app(GenerateReferenceBallotDemo::class), $binding['revision_id'], $cluster);
        }
        $this->generator->execute($style, $this->directory($id), ['source.json' => $source, 'review-request.json' => CanonicalJson::encode($request)], $renderer);

        return $id;
    }

    public function inspect(string $id): array
    {
        return $this->inspectWithSources($id, $this->bundleSources($id));
    }

    private function inspectWithSources(string $id, VerifiedElectionSources $inputs): array
    {
        $directory = $this->directory($id);
        $request = $this->json($directory.'/review-request.json');
        if (isset($request['authoring'])) {
            app(AuthoringStore::class)->assertBinding($request['authoring']);
            if (($request['authoring']['bundle_id'] ?? null) !== $id) {
                throw new RuntimeException('Database bundle identity does not match.');
            }
        }
        $resolved = $this->resolve($this->bytes($directory.'/source.json'), $request, $inputs);
        $style = $this->json($directory.'/style.json');
        $manifest = $this->json($directory.'/manifest.json');
        $mapping = $this->json($directory.'/mapping.json');
        if (array_key_exists('bdt', $request)
            && (! isset($style['bdt']) || CanonicalJson::encode($request['bdt']) !== CanonicalJson::encode($manifest['bdt'] ?? null))) {
            throw new RuntimeException('Selected BDT identity does not match the review bundle.');
        }
        if (($request['profile'] ?? null) === RenderFullFaceReviewedDemo::PROFILE) {
            RenderFullFaceReviewedDemo::assertScope($resolved->definition, $request['cluster_id']);
            if ($request['cluster_id'] === '39010001') {
                RenderFullFaceReviewedDemo::assertContestStyle($resolved->definition, $request['cluster_id']);
            }
            RenderFullFaceReviewedDemo::assertMapping($resolved->definition, $mapping, $request['cluster_id']);
            $reference = config('ems.reference_ballot_faces.2025NLE.'.$request['cluster_id']);
            $identity = CanonicalJson::encode(app(GenerateReferenceBallotDemo::class)->choice());
            if (! isset($request['authoring'], $reference['input_set']) || $inputs->inputSet !== $reference['input_set'] || isset($style['bdt'])
                || ($manifest['profile'] ?? null) !== RenderFullFaceReviewedDemo::PROFILE
                || ($mapping['profile'] ?? null) !== RenderFullFaceReviewedDemo::PROFILE
                || ($manifest['obt_sha256'] ?? null) !== ($reference['sha256'] ?? null)
                || CanonicalJson::encode($manifest['bdt'] ?? null) !== $identity
                || CanonicalJson::encode($mapping['bdt'] ?? null) !== $identity) {
                throw new RuntimeException('Full-face review profile or BDT identity is altered.');
            }
        } elseif (isset($request['profile']) || isset($manifest['profile'])) {
            throw new RuntimeException('Unknown OBT review profile.');
        } elseif (isset($style['bdt'])) {
            $design = BallotDesignTemplate::fromArray($style['bdt']);
            $resolved = $this->designs->execute($resolved, $design);
            if (CanonicalJson::encode($manifest['bdt'] ?? null) !== CanonicalJson::encode($design->identity())
                || CanonicalJson::encode($mapping['bdt'] ?? null) !== CanonicalJson::encode($design->identity())) {
                throw new RuntimeException('OBT BDT identity is altered.');
            }
        } elseif (isset($manifest['bdt']) || isset($mapping['bdt'])) {
            throw new RuntimeException('OBT BDT definition is missing.');
        }
        $expected = [];
        foreach ($resolved->definition->contests as $contest) {
            foreach ($contest['candidates'] as $candidate) {
                $expected[] = [$contest['contest_id'], $candidate['code']];
            }
        }
        $actual = array_map(static fn ($field) => [$field['contest_id'], $field['candidate_code']], $mapping['fields'] ?? []);
        if ($expected !== $actual || ($mapping['election_id'] ?? null) !== $resolved->definition->electionId
            || ($mapping['ballot_style_id'] ?? null) !== $resolved->definition->styleId
            || count(array_unique(array_column($mapping['fields'], 'field_name'))) !== count($expected)) {
            throw new RuntimeException('OBT field mapping does not match resolved contests.');
        }
        if (($manifest['schema_version'] ?? null) !== 'ems-obt-review.v1'
            || ($manifest['status'] ?? null) !== 'generated_review_required'
            || CanonicalJson::encode($style) !== CanonicalJson::encode($resolved->definition->toArray())
            || CanonicalJson::encode($manifest['inputs'] ?? []) !== CanonicalJson::encode($resolved->evidence)
            || ($manifest['ballot_style_id'] ?? null) !== $resolved->definition->styleId
            || ($manifest['demonstration'] ?? null) !== $resolved->definition->demonstration
            || ($manifest['obt_sha256'] ?? null) !== hash('sha256', $this->bytes($directory.'/obt.pdf'))
            || ($manifest['mapping_sha256'] ?? null) !== hash('sha256', CanonicalJson::encode($mapping))) {
            throw new RuntimeException('OBT bundle is altered or stale.');
        }
        $hashes = [];
        foreach (self::FILES as $file) {
            $hashes[$file] = hash('sha256', $this->bytes($directory.'/'.$file));
        }
        $fingerprint = hash('sha256', CanonicalJson::encode($hashes));
        $approval = is_file($directory.'/approval.json') ? $this->json($directory.'/approval.json') : null;
        if ($approval !== null && (($approval['schema_version'] ?? null) !== 'ems-obt-approval.v1'
            || ($approval['authority'] ?? null) !== 'local_operator_attestation'
            || ($approval['bundle_sha256'] ?? null) !== $fingerprint
            || ($approval['status'] ?? null) !== ($resolved->definition->demonstration ? 'approved_demo' : 'approved_local_review')
            || empty($approval['reviewer']) || empty($approval['review_reference']))) {
            throw new RuntimeException('Approval does not match the reviewed OBT bundle.');
        }

        return ['id' => $id, 'request' => $request, 'source' => $this->json($directory.'/source.json'), 'style' => $style, 'mapping' => $mapping, 'manifest' => $manifest, 'hashes' => $hashes, 'fingerprint' => $fingerprint, 'approval' => $approval];
    }

    public function approve(string $id, string $fingerprint, string $reviewer, string $reference, ?int $actorId = null): void
    {
        $bundle = $this->inspect($id);
        if ($bundle['fingerprint'] !== $fingerprint || trim($reviewer) === '' || trim($reference) === '') {
            throw new RuntimeException('Review identity or preview fingerprint is invalid.');
        }
        $approval = ['schema_version' => 'ems-obt-approval.v1', 'status' => $bundle['manifest']['demonstration'] ? 'approved_demo' : 'approved_local_review', 'bundle_sha256' => $fingerprint, 'reviewer' => trim($reviewer), 'review_reference' => trim($reference), 'approved_at' => gmdate('c'), 'authority' => 'local_operator_attestation'];
        if ($actorId !== null) {
            $approval['authenticated_user_id'] = $actorId;
        }
        $directory = $this->directory($id);
        $temp = tempnam($directory, '.approval-');
        try {
            $bytes = CanonicalJson::encode($approval);
            if (file_put_contents($temp, $bytes) !== strlen($bytes) || ! @link($temp, $directory.'/approval.json')) {
                throw new RuntimeException('Approval already exists or could not be published.');
            }
        } finally {
            unlink($temp);
        }
    }

    public function inputs(string $id): VerifiedElectionInputs
    {
        $sources = $this->bundleSources($id);
        $bundle = $this->inspectWithSources($id, $sources);
        if ($bundle['approval'] === null) {
            throw new RuntimeException('OBT must be approved before package binding.');
        }

        $approval = ['bundle_id' => $id, 'bundle_sha256' => $bundle['fingerprint'], 'mapping_sha256' => $bundle['manifest']['mapping_sha256'], 'approval_sha256' => hash('sha256', $this->bytes($this->directory($id).'/approval.json')), 'approval_status' => $bundle['approval']['status'], 'cluster_id' => $bundle['request']['cluster_id']];
        if ($sources->inputSet !== null) {
            $approval['input_set'] = $sources->inputSet;
        }

        return new VerifiedElectionInputs($sources->electionId, $sources->pop, $sources->rules, $sources->candidates, $bundle['manifest']['obt_sha256'], $bundle['manifest']['ballot_style_id'], $sources->referenceData, $approval, $bundle['style']['contests']);
    }

    private function bundleSources(string $id): VerifiedElectionSources
    {
        $request = $this->json($this->directory($id).'/review-request.json');
        $binding = $request['authoring'] ?? null;
        if ($binding !== null) {
            app(AuthoringStore::class)->assertBinding($binding);
        }

        return $this->sources->sources(inputSet: $binding['dependencies']['input_set'] ?? null);
    }

    public function pdf(string $id): string
    {
        $this->inspect($id);

        return $this->bytes($this->directory($id).'/obt.pdf');
    }

    private function resolve(string $source, array $request, VerifiedElectionSources $inputs): ResolvedObtStyle
    {
        $review = $request['source_review'];
        if ($inputs->inputSet !== null && ($review['status'] !== 'reviewed_demo'
            || ($request['cluster_id'] ?? null) !== (config('ems.input_sets', [])[$inputs->inputSet]['cluster_id'] ?? null))) {
            throw new RuntimeException('Registered historical inputs may only be used for their demonstration cluster.');
        }
        $configuration = (new LoadJurisdictionConfiguration)->fromJson($source, $review['sha256'], $review['reference'], $review['version'], $review['status']);
        if (isset($request['authoring'])) {
            $dependencies = $inputs->dependencies();
            if (CanonicalJson::encode($dependencies) !== CanonicalJson::encode($request['authoring']['dependencies'])) {
                throw new RuntimeException('Database revision inputs are stale.');
            }
        }
        if ($inputs->rules->hash() !== $request['rules_sha256']) {
            throw new RuntimeException('Mounted election rules changed; generate a new review bundle.');
        }

        $resolved = $this->resolver->resolve($inputs->pop, $inputs->candidates, $configuration, $request['cluster_id'], $request['label'], $review['status'] === 'reviewed_demo');
        if (isset($request['election_title'])) {
            $definition = $resolved->definition;

            return new ResolvedObtStyle(new ObtDefinition(
                $definition->electionId, $definition->styleId, $definition->label,
                $definition->contests, $definition->demonstration,
                electionTitle: $request['election_title'],
            ), $resolved->evidence);
        }

        return $resolved;
    }

    private function directory(string $id): string
    {
        if (! preg_match('/\A[a-f0-9]{64}\z/', $id)) {
            throw new RuntimeException('Invalid review bundle identifier.');
        }

        return rtrim(config('ems.obt_review_root'), '/').'/'.$id;
    }

    private function bytes(string $path): string
    {
        if (! is_file($path) || is_link($path)) {
            throw new RuntimeException('Required review artifact is missing or is a symbolic link.');
        }

        return file_get_contents($path);
    }

    private function json(string $path): array
    {
        return json_decode($this->bytes($path), true, 512, JSON_THROW_ON_ERROR);
    }
}
