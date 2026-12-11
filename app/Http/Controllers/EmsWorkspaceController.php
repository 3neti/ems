<?php

namespace App\Http\Controllers;

use App\Ems\Authoring\AuthoringStore;
use App\Ems\Authoring\BallotDesignVersions;
use App\Ems\Authoring\ElectionAuthoring;
use App\Ems\Obt\GenerateReferenceBallotDemo;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use LBHurtado\BallotPdf\Domain\Obt\BallotDesignTemplate;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class EmsWorkspaceController extends Controller
{
    public function index(Request $request, AuthoringStore $store, BallotDesignVersions $designs, GenerateReferenceBallotDemo $demo): Response
    {
        $this->requireNamed($request);
        $election = (string) config('ems.election_id');
        $store->authorize($request->user(), $election, 'view');
        $electionId = DB::table('ems_elections')->where('code_hash', hash('sha256', $election))->value('id');
        $revisions = DB::table('ems_revisions')->where('election_id', $electionId)->orderByDesc('number')->limit(50)->get();
        $selected = null;
        $source = null;
        $validations = [];
        $runs = [];
        if ($id = $request->query('revision')) {
            $selected = $store->revision((string) $id);
            abort_unless($selected->election_code === $election, 404);
            $source = DB::table('ems_source_imports')->where('revision_id', $id)->where('revision_version', $selected->version)->first();
            if ($source) {
                $validations = DB::table('ems_validation_runs')->where('source_id', $source->id)->orderByDesc('created_at')->limit(20)->get();
            }
            $runs = DB::table('ems_generation_runs')->where('revision_id', $id)->orderByDesc('created_at')->limit(20)->get();
        }

        $reference = $this->referenceFace($selected, $source);
        $inputSets = [];
        foreach (config('ems.input_sets', []) as $key => $mount) {
            if ($mount['election_id'] === $election
                && is_file($mount['root']."/rules/{$election}/rules.json")
                && is_file($mount['root']."/candidates/{$election}/candidates.json")) {
                $inputSets[] = ['id' => $key, 'label' => $mount['label']];
            }
        }
        $inputSet = $selected ? $store->inputSet($selected) : null;
        $choices = $designs->choices($election);
        $fullFace = $this->canGenerateReferenceDemo($selected, $source, $reference);
        if ($fullFace) {
            $choices[] = $demo->choice();
        }
        $run = $request->query('reference_run');
        $compared = $fullFace && is_string($run) && $demo->pdf($selected->id, $run, $reference['sha256']) !== null;

        return Inertia::render('Ems/Workspace', ['election' => $election, 'operator' => ['name' => $request->user()->name, 'role' => $store->role($request->user(), $election)], 'revisions' => $revisions, 'selected' => $selected, 'source' => $source, 'validations' => $validations, 'runs' => $runs, 'designs' => $choices, 'referenceDesignHash' => $fullFace ? GenerateReferenceBallotDemo::DESIGN_SHA256 : null, 'designColors' => array_keys(BallotDesignTemplate::palette()),
            'inputSets' => $inputSets, 'selectedInputSet' => $inputSet,
            'referenceDemo' => $compared ? ['sha256' => $reference['sha256'], 'url' => route('ems.workspace.reference-demo', ['id' => $selected->id, 'run' => $run], false)] : null,
            'referenceBallot' => $reference ? ['label' => $reference['label'], 'pages' => count($reference['page_sha256'] ?? []), 'url' => route('ems.workspace.reference-ballot', ['id' => $selected->id], false)] : null]);
    }

    public function referenceDemoPdf(string $id, string $run, Request $request, AuthoringStore $store, GenerateReferenceBallotDemo $demo): \Illuminate\Http\Response
    {
        $this->requireNamed($request);
        $election = (string) config('ems.election_id');
        $store->authorize($request->user(), $election, 'view');
        $revision = $store->revision($id);
        abort_unless($revision->election_code === $election, 404);
        $source = DB::table('ems_source_imports')->where('revision_id', $id)->where('revision_version', $revision->version)->first();
        $reference = $this->referenceFace($revision, $source);
        abort_unless($this->canGenerateReferenceDemo($revision, $source, $reference), 404);
        $case = $reference['case_id'] ?? GenerateReferenceBallotDemo::CASE_ID;
        $bytes = $demo->pdf($id, $run, $reference['sha256'], $case);
        abort_if($bytes === null, 404);
        if ($request->query('page') !== null) {
            $page = $this->comparisonPageNumber($request);

            return $this->comparisonImage($demo->page($id, $run, $page, $case), $reference, $page);
        }

        return response($bytes)->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="generated-full-face-demo.pdf"')
            ->header('Cache-Control', 'no-store');
    }

    private function canGenerateReferenceDemo(?object $revision, ?object $source, ?array $reference): bool
    {
        return $reference !== null && $revision?->state === 'validated'
            && $revision->election_code === '2025NLE' && in_array($source?->cluster_id, ['10270021', '10270003', '39010001'], true);
    }

    public function referenceBallot(string $id, Request $request, AuthoringStore $store): \Illuminate\Http\Response
    {
        $this->requireNamed($request);
        $election = (string) config('ems.election_id');
        $store->authorize($request->user(), $election, 'view');
        $revision = $store->revision($id);
        abort_unless($revision->election_code === $election, 404);
        $source = DB::table('ems_source_imports')->where('revision_id', $id)->where('revision_version', $revision->version)->first();
        $reference = $this->referenceFace($revision, $source);
        abort_unless($reference, 404);
        $bytes = @file_get_contents($reference['path']);
        abort_unless(is_string($bytes) && hash('sha256', $bytes) === $reference['sha256'], 422, 'Reference ballot integrity check failed.');
        if ($request->query('page') !== null) {
            $page = $this->comparisonPageNumber($request);

            return $this->comparisonImage(dirname($reference['path']).'/'.($reference['page_prefix'] ?? 'sinipian').'-page-'.$page.'.png', $reference, $page);
        }

        return response($bytes)->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="reference-ballot-demo.pdf"')
            ->header('Cache-Control', 'no-store');
    }

    private function comparisonPageNumber(Request $request): int
    {
        $page = $request->query('page');
        abort_unless(in_array($page, ['1', '2'], true), 404);

        return (int) $page;
    }

    private function comparisonImage(string $path, array $reference, int $page): \Illuminate\Http\Response
    {
        $expected = $reference['page_sha256'][$page] ?? null;
        abort_unless($expected, 404);
        $bytes = @file_get_contents($path);
        abort_unless(is_string($bytes) && hash('sha256', $bytes) === $expected, 422, 'Comparison page integrity check failed.');

        return response($bytes)->header('Content-Type', 'image/png')->header('Cache-Control', 'no-store');
    }

    private function referenceFace(?object $revision, ?object $source): ?array
    {
        if (! $revision?->demonstration || ! $source) {
            return null;
        }

        $reference = config('ems.reference_ballot_faces', [])[$revision->election_code][$source->cluster_id] ?? null;

        return $reference && is_file($reference['path']) ? $reference : null;
    }

    public function saveDesign(string $id, Request $request, AuthoringStore $store, BallotDesignVersions $designs): RedirectResponse
    {
        $this->requireNamed($request);
        $election = (string) config('ems.election_id');
        $store->authorize($request->user(), $election, 'create');
        abort_unless($store->revision($id)->election_code === $election, 404);
        $data = $request->validate(['parent' => 'required|string|size:64', 'color' => 'required|string|in:'.implode(',', array_keys(BallotDesignTemplate::palette()))]);

        return $this->perform(function () use ($designs, $request, $election, $data, $id): string {
            $designs->append($request->user(), $election, $data['parent'], $data['color']);

            return $id;
        });
    }

    public function create(Request $request, ElectionAuthoring $service): RedirectResponse
    {
        $this->requireNamed($request);

        return $this->perform(fn () => $service->create($request->user(), $request->all()));
    }

    public function import(string $id, Request $request, ElectionAuthoring $service): RedirectResponse
    {
        $this->requireNamed($request);
        $data = $request->validate(['version' => 'required|integer|min:1', 'source' => 'required|file|max:2048', 'sha256' => 'required|string', 'reference' => 'required|string', 'source_version' => 'required|string', 'cluster_id' => 'required|string', 'label' => 'required|string']);

        return $this->perform(function () use ($id, $request, $service, $data): string {
            $service->import($request->user(), $id, (int) $data['version'], $request->file('source')->getContent(), $data);

            return $id;
        });
    }

    public function validateSource(string $id, Request $request, ElectionAuthoring $service): RedirectResponse
    {
        $this->requireNamed($request);
        $data = $request->validate(['version' => 'required|integer|min:1', 'reference' => 'required|string|max:500', 'confirmed' => 'accepted']);

        return $this->perform(function () use ($request, $service, $data, $id): string {
            $service->validateSource($request->user(), $id, (int) $data['version'], $data['reference']);

            return $id;
        });
    }

    public function generate(string $id, Request $request, ElectionAuthoring $service, BallotDesignVersions $designs, AuthoringStore $store, GenerateReferenceBallotDemo $demo): RedirectResponse
    {
        $this->requireNamed($request);

        $data = $request->validate(['design_sha256' => 'required|string|size:64']);
        if ($data['design_sha256'] === GenerateReferenceBallotDemo::DESIGN_SHA256) {
            $election = (string) config('ems.election_id');
            $store->authorize($request->user(), $election, 'generate');
            $revision = $store->revision($id);
            abort_unless($revision->election_code === $election, 404);
            $source = DB::table('ems_source_imports')->where('revision_id', $id)->where('revision_version', $revision->version)->first();
            $reference = $this->referenceFace($revision, $source);
            abort_unless($this->canGenerateReferenceDemo($revision, $source, $reference), 404);
            if (isset($reference['input_set']) && $store->inputSet($revision) === $reference['input_set']) {
                return $this->perform(fn () => $service->generate($request->user(), $id, fullFaceDemo: true), true);
            }
            abort_unless($source->cluster_id === '10270021', 404);
            try {
                $run = $demo->generate($id, $reference);
            } catch (\RuntimeException $exception) {
                throw ValidationException::withMessages(['operation' => $exception->getMessage()]);
            }

            return to_route('ems.workspace', ['revision' => $id, 'reference_run' => $run]);
        }
        $design = $designs->find((string) config('ems.election_id'), $data['design_sha256']);
        if ($design === null) {
            throw ValidationException::withMessages(['design_sha256' => 'Select an available ballot design version.']);
        }

        return $this->perform(fn () => $service->generate($request->user(), $id, $design), true);
    }

    private function requireNamed(Request $request): void
    {
        abort_unless(config('ems.access_mode') === 'named' && $request->user(), 403, 'Named operator access is required.');
    }

    private function perform(\Closure $action, bool $obt = false): RedirectResponse
    {
        try {
            $id = $action();

            return $obt ? to_route('ems.obt.show', ['id' => $id]) : to_route('ems.workspace', ['revision' => $id]);
        } catch (\RuntimeException|\InvalidArgumentException $exception) {
            if ($exception instanceof HttpExceptionInterface) {
                throw $exception;
            }
            if ($exception instanceof QueryException) {
                report($exception);
                throw ValidationException::withMessages(['operation' => 'Database operation failed. No filesystem fallback was used.']);
            }
            throw ValidationException::withMessages(['operation' => $exception->getMessage()]);
        }
    }
}
