<?php

namespace App\Http\Controllers;

use App\Ems\Authoring\AuthoringStore;
use App\Ems\Compilation\CompilePrecinctPackage;
use App\Ems\Obt\ReviewObtWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class EmsObtController extends Controller
{
    public function index(ReviewObtWorkflow $workflow): Response|RedirectResponse
    {
        if (config('ems.access_mode') === 'named') {
            return to_route('ems.workspace');
        }

        return Inertia::render('Ems/ObtReview', ['sources' => $workflow->sourceIds()]);
    }

    public function generate(Request $request, ReviewObtWorkflow $workflow): RedirectResponse
    {
        abort_if(config('ems.access_mode') === 'named', 403, 'Import and validate sources through the named workspace.');
        $data = $request->validate(['source' => 'required|string|max:100', 'cluster' => 'required|string|max:100', 'label' => 'required|string|max:200']);
        try {
            $id = $workflow->generate($data['source'], $data['cluster'], $data['label']);

            return to_route('ems.obt.show', ['id' => $id]);
        } catch (\Throwable $exception) {
            throw ValidationException::withMessages(['review' => $exception->getMessage()]);
        }
    }

    public function show(string $id, ReviewObtWorkflow $workflow): Response
    {
        $this->authorizeBundle($id, 'view');
        try {
            return Inertia::render('Ems/ObtReview', ['sources' => $workflow->sourceIds(), 'bundle' => $workflow->inspect($id)] + $this->operatorProps());
        } catch (\Throwable $exception) {
            return Inertia::render('Ems/ObtReview', ['sources' => $workflow->sourceIds(), 'failure' => $exception->getMessage()] + $this->operatorProps());
        }
    }

    public function pdf(string $id, ReviewObtWorkflow $workflow): \Illuminate\Http\Response
    {
        $this->authorizeBundle($id, 'view');
        try {
            return response($workflow->pdf($id))->header('Content-Type', 'application/pdf')->header('Content-Disposition', 'inline; filename="obt-review.pdf"')->header('Cache-Control', 'no-store');
        } catch (\Throwable $exception) {
            abort(422, $exception->getMessage());
        }
    }

    public function approve(string $id, Request $request, ReviewObtWorkflow $workflow): RedirectResponse
    {
        $this->authorizeBundle($id, 'review');
        if (config('ems.access_mode') === 'named') {
            $request->merge(['reviewer' => $request->user()->name]);
        }
        $data = $request->validate(['fingerprint' => 'required|string|size:64', 'reviewer' => 'required|string|max:200', 'reference' => 'required|string|max:500', 'confirmed' => 'accepted']);
        try {
            $workflow->approve($id, $data['fingerprint'], $data['reviewer'], $data['reference'], config('ems.access_mode') === 'named' ? $request->user()->id : null);
            if (config('ems.access_mode') === 'named') {
                app(AuthoringStore::class)->event($request->user(), (string) config('ems.election_id'), 'obt.approved', ['bundle_id' => $id, 'fingerprint' => $data['fingerprint']]);
            }

            return to_route('ems.obt.show', ['id' => $id]);
        } catch (\Throwable $exception) {
            throw ValidationException::withMessages(['review' => $exception->getMessage()]);
        }
    }

    public function compile(string $id, ReviewObtWorkflow $workflow, CompilePrecinctPackage $compiler): Response
    {
        $this->authorizeBundle($id, 'generate');
        try {
            $inputs = $workflow->inputs($id);
            $artifacts = $compiler->compileVerifiedCluster($inputs, $inputs->obtApproval['cluster_id']);

            return Inertia::render('Ems/Compile', ['namedAccess' => config('ems.access_mode') === 'named', 'electionId' => $inputs->electionId, 'result' => ['status' => 'compiled', 'summary' => $artifacts[0]->summary, 'approved_obt' => $inputs->obtApproval,
                'packages' => array_map(static fn ($artifact) => ['compilation_hash' => $artifact->compilationHash, 'directory' => $artifact->directory, 'package' => $artifact->package], $artifacts)]]);
        } catch (\Throwable $exception) {
            throw ValidationException::withMessages(['review' => $exception->getMessage()]);
        }
    }

    private function authorizeBundle(string $id, string $operation): void
    {
        if (config('ems.access_mode') !== 'named') {
            return;
        }
        $run = DB::table('ems_generation_runs')->where('bundle_id', $id)->first();
        abort_unless($run, 404);
        $store = app(AuthoringStore::class);
        $revision = $store->revision($run->revision_id);
        abort_unless($revision->election_code === config('ems.election_id'), 404);
        $store->authorize(request()->user(), $revision->election_code, $operation);
    }

    private function operatorProps(): array
    {
        $named = config('ems.access_mode') === 'named';
        $role = $named ? app(AuthoringStore::class)->role(request()->user(), (string) config('ems.election_id')) : null;

        return ['namedAccess' => $named, 'operatorName' => $named ? request()->user()->name : null, 'canApprove' => ! $named || in_array($role, ['reviewer', 'administrator'], true)];
    }
}
