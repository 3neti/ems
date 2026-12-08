<?php

namespace App\Http\Controllers;

use App\Ems\Contracts\BatchCompiler;
use App\Ems\Contracts\ElectionInputVerifier;
use App\Ems\Contracts\PrecinctCompiler;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class EmsCompilationController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Ems/Compile', ['electionId' => config('ems.election_id'), 'namedAccess' => config('ems.access_mode') === 'named']);
    }

    public function preview(ElectionInputVerifier $verify): Response
    {
        try {
            return Inertia::render('Ems/Compile', ['electionId' => config('ems.election_id'), 'namedAccess' => config('ems.access_mode') === 'named', 'inputs' => $verify->execute()->toArray()]);
        } catch (\Throwable $exception) {
            return Inertia::render('Ems/Compile', ['electionId' => config('ems.election_id'), 'namedAccess' => config('ems.access_mode') === 'named', 'error' => $exception->getMessage()]);
        }
    }

    public function compile(Request $request, PrecinctCompiler $compile): Response
    {
        abort_if(config('ems.access_mode') === 'named', 403, 'Compile from an approved workspace OBT.');
        try {
            if ($request->filled('clustered_precinct_id')) {
                $artifacts = $compile->executeCluster((string) $request->string('clustered_precinct_id'), $request->input('ballot_style_id'));

                return Inertia::render('Ems/Compile', ['electionId' => config('ems.election_id'), 'result' => [
                    'status' => 'compiled', 'summary' => $artifacts[0]->summary,
                    'packages' => array_map(static fn ($artifact) => ['compilation_hash' => $artifact->compilationHash, 'directory' => $artifact->directory, 'package' => $artifact->package], $artifacts),
                ]]);
            }
            $artifact = $compile->execute((string) $request->string('precinct_id'), $request->input('ballot_style_id'));

            return Inertia::render('Ems/Compile', ['electionId' => config('ems.election_id'), 'result' => ['status' => 'compiled', 'compilation_hash' => $artifact->compilationHash, 'directory' => $artifact->directory, 'package' => $artifact->package, 'summary' => $artifact->summary]]);
        } catch (\Throwable $exception) {
            return Inertia::render('Ems/Compile', ['electionId' => config('ems.election_id'), 'error' => $exception->getMessage()]);
        }
    }

    public function batch(Request $request, BatchCompiler $batch): Response
    {
        abort_if(config('ems.access_mode') === 'named', 403, 'Named workspace batch commissioning is not implemented.');
        $ids = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', (string) $request->input('precinct_ids', '')) ?: [])));

        return Inertia::render('Ems/Compile', ['electionId' => config('ems.election_id'), 'batch' => $batch->execute($ids)]);
    }
}
