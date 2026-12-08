<?php

namespace App\Http\Controllers;

use App\Ems\Authoring\AuthoringStore;
use App\Ems\Authoring\BallotDesignVersions;
use App\Ems\Authoring\ElectionAuthoring;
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
    public function index(Request $request, AuthoringStore $store, BallotDesignVersions $designs): Response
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

        return Inertia::render('Ems/Workspace', ['election' => $election, 'operator' => ['name' => $request->user()->name, 'role' => $store->role($request->user(), $election)], 'revisions' => $revisions, 'selected' => $selected, 'source' => $source, 'validations' => $validations, 'runs' => $runs, 'designs' => $designs->choices($election), 'designColors' => array_keys(BallotDesignTemplate::palette())]);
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

    public function generate(string $id, Request $request, ElectionAuthoring $service, BallotDesignVersions $designs): RedirectResponse
    {
        $this->requireNamed($request);

        $data = $request->validate(['design_sha256' => 'required|string|size:64']);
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
