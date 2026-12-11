<?php

namespace App\Ems\Obt;

use LBHurtado\BallotPdf\Contracts\ObtRenderer;
use LBHurtado\BallotPdf\Domain\Obt\ObtDefinition;
use LBHurtado\BallotPdf\Domain\Obt\RenderedObt;
use RuntimeException;

final readonly class RenderFullFaceReviewedDemo implements ObtRenderer
{
    public const PROFILE = 'ems-full-face-historical-demo.v1';

    public function __construct(private GenerateReferenceBallotDemo $demo, private string $revisionId, private string $cluster) {}

    public function render(ObtDefinition $definition): RenderedObt
    {
        self::assertContestStyle($definition, $this->cluster);
        $prefix = self::contestPrefix($this->cluster);
        $reference = config('ems.reference_ballot_faces.2025NLE.'.$this->cluster);
        $case = $reference['case_id'] ?? GenerateReferenceBallotDemo::CASE_ID;
        $run = $this->demo->generate($this->revisionId, $reference);
        $mapping = $this->demo->mapping($this->revisionId, $run, $case);
        $fields = array_map(static fn (array $control): array => [
            'contest_id' => $prefix.'-'.$control['contest_id'],
            'candidate_code' => $control['code'],
            'field_name' => 'choice_'.hash('sha256', $control['code']),
            'maximum_selections' => $control['maximum_selections'],
            'page' => $control['page'],
            'circle' => $control['circle'],
        ], $mapping['candidate_controls']);
        $result = [
            'profile' => self::PROFILE,
            'election_id' => $definition->electionId,
            'ballot_style_id' => $definition->styleId,
            'cluster_id' => $mapping['context']['clustered_precinct_id'],
            'bdt' => $this->demo->choice(),
            'fields' => $fields,
        ];
        self::assertMapping($definition, $result, $this->cluster);

        return new RenderedObt($this->demo->pdf($this->revisionId, $run, $reference['sha256'], $case) ?? throw new RuntimeException('Full-face PDF integrity check failed.'), $result);
    }

    public static function assertScope(ObtDefinition $definition, string $cluster): void
    {
        if (! $definition->demonstration || $definition->electionId !== '2025NLE' || ! in_array($cluster, ['10270021', '10270003', '39010001'], true)) {
            throw new RuntimeException('The full-face approval profile is limited to registered 2025NLE demonstrations.');
        }
    }

    private static function contestPrefix(string $cluster): string
    {
        return $cluster === '39010001' ? 'MANILA-1ST-DISTRICT' : 'SANTA-TERESITA';
    }

    public static function assertContestStyle(ObtDefinition $definition, string $cluster): void
    {
        self::assertScope($definition, $cluster);
        $prefix = self::contestPrefix($cluster);
        $bundle = config('ems.reference_ballot_faces.2025NLE.'.$cluster.'.bundle', config('ems.reference_demo.bundle'));
        $expectedHash = $cluster === '39010001'
            ? 'b121605d9efc346b15ed1adc9cbe3b434413db8b30405f992b9b3209e4a661d6'
            : '3bf85847f401107c0409e07224c584cedaee351fe6b0bfec0cbb90972c473aa8';
        $bytes = @file_get_contents($bundle.'/'.$prefix.'-style.json');
        if (! is_string($bytes) || hash('sha256', $bytes) !== $expectedHash) {
            throw new RuntimeException('Full-face source dataset hash mismatch.');
        }
        $style = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
        $expected = array_map(static fn (array $contest): array => [
            'contest_id' => $prefix.'-'.$contest['id'],
            'title' => $contest['title'],
            'maximum_selections' => $contest['maximum_selections'],
            'candidates' => array_map(static fn (array $candidate): array => ['code' => $candidate['code'], 'name' => $candidate['label']], $contest['candidates']),
        ], $style['contests']);
        if ($expected !== $definition->contests) {
            throw new RuntimeException('Full-face source does not match the validated contest order, labels, codes and limits.');
        }
    }

    public static function assertMapping(ObtDefinition $definition, array $mapping, string $cluster = '10270021'): void
    {
        self::assertScope($definition, $cluster);
        if (($mapping['cluster_id'] ?? null) !== $cluster) {
            throw new RuntimeException('Full-face mapping belongs to a different cluster.');
        }
        $expected = [];
        foreach ($definition->contests as $contest) {
            foreach ($contest['candidates'] as $candidate) {
                $expected[] = [$contest['contest_id'], $candidate['code'], 'choice_'.hash('sha256', $candidate['code']), $contest['maximum_selections'], $contest['contest_id'] === self::contestPrefix($cluster).'-PARTY_LIST' ? 2 : 1];
            }
        }
        $actual = array_map(static fn (array $field): array => [
            $field['contest_id'] ?? null, $field['candidate_code'] ?? null, $field['field_name'] ?? null, $field['maximum_selections'] ?? null, $field['page'] ?? null,
        ], $mapping['fields'] ?? []);
        if ($actual !== $expected || count($expected) !== ($cluster === '39010001' ? 269 : 254)) {
            throw new RuntimeException('Full-face mapping differs from the validated historical ballot.');
        }
    }
}
