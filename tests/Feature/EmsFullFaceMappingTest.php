<?php

use App\Ems\Obt\RenderFullFaceReviewedDemo;
use LBHurtado\BallotPdf\Domain\Obt\ObtDefinition;

it('rejects wrong full-face widget identities, pages, limits and non-demo use', function (): void {
    $candidates = array_map(fn ($index) => ['code' => 'DEMO-'.$index, 'name' => 'Demo '.$index], range(1, 254));
    $contest = ['contest_id' => 'SANTA-TERESITA-PARTY_LIST', 'title' => 'Party List', 'maximum_selections' => 1, 'candidates' => $candidates];
    $definition = new ObtDefinition('2025NLE', 'DEMO-STYLE', 'Demo', [$contest]);
    $mapping = ['cluster_id' => '10270021', 'fields' => array_map(fn ($candidate) => [
        'contest_id' => $contest['contest_id'], 'candidate_code' => $candidate['code'],
        'field_name' => 'choice_'.hash('sha256', $candidate['code']), 'maximum_selections' => 1, 'page' => 2,
    ], $candidates)];

    RenderFullFaceReviewedDemo::assertMapping($definition, $mapping);
    $antipolo = array_replace($mapping, ['cluster_id' => '10270003']);
    RenderFullFaceReviewedDemo::assertMapping($definition, $antipolo, '10270003');
    expect(fn () => RenderFullFaceReviewedDemo::assertMapping($definition, $antipolo, '10270021'))
        ->toThrow(RuntimeException::class, 'different cluster');
    expect(fn () => RenderFullFaceReviewedDemo::assertMapping($definition, $mapping, '10270003'))
        ->toThrow(RuntimeException::class, 'different cluster');
    expect(fn () => RenderFullFaceReviewedDemo::assertScope($definition, '10270004'))
        ->toThrow(RuntimeException::class, 'limited');
    foreach (['field_name' => 'wrong', 'maximum_selections' => 2, 'page' => 1] as $key => $value) {
        $changed = $mapping;
        $changed['fields'][0][$key] = $value;
        expect(fn () => RenderFullFaceReviewedDemo::assertMapping($definition, $changed))->toThrow(RuntimeException::class, 'mapping differs');
    }
    $official = new ObtDefinition('2025NLE', 'DEMO-STYLE', 'Demo', [$contest], false);
    expect(fn () => RenderFullFaceReviewedDemo::assertMapping($official, $mapping))->toThrow(RuntimeException::class, 'limited');
});

it('requires Manila widget count and cluster identity without accepting a Santa Teresita mapping', function (): void {
    $candidates = array_map(fn ($index) => ['code' => 'MANILA-'.$index, 'name' => 'Demo '.$index], range(1, 269));
    $contest = ['contest_id' => 'MANILA-1ST-DISTRICT-PARTY_LIST', 'title' => 'Party List', 'maximum_selections' => 1, 'candidates' => $candidates];
    $definition = new ObtDefinition('2025NLE', 'MANILA-DEMO-STYLE', 'Demo', [$contest]);
    $mapping = ['cluster_id' => '39010001', 'fields' => array_map(fn ($candidate) => [
        'contest_id' => $contest['contest_id'], 'candidate_code' => $candidate['code'],
        'field_name' => 'choice_'.hash('sha256', $candidate['code']), 'maximum_selections' => 1, 'page' => 2,
    ], $candidates)];

    RenderFullFaceReviewedDemo::assertMapping($definition, $mapping, '39010001');
    expect(fn () => RenderFullFaceReviewedDemo::assertMapping($definition, $mapping, '10270003'))
        ->toThrow(RuntimeException::class, 'different cluster');
    $wrongCount = array_slice($candidates, 0, 254);
    $wrongDefinition = new ObtDefinition('2025NLE', 'MANILA-DEMO-STYLE', 'Demo', [array_replace($contest, ['candidates' => $wrongCount])]);
    $mapping['fields'] = array_slice($mapping['fields'], 0, 254);
    expect(fn () => RenderFullFaceReviewedDemo::assertMapping($wrongDefinition, $mapping, '39010001'))
        ->toThrow(RuntimeException::class, 'mapping differs');
});
