<?php

namespace App\Providers;

use App\Ems\Capabilities\EmsActionCapabilities;
use App\Ems\Compilation\CompilePrecinctPackage;
use App\Ems\Compilation\CompilePrecinctPackageBatch;
use App\Ems\Compilation\PersistCompilationArtifact;
use App\Ems\Compilation\ResolveMountedBallotStyle;
use App\Ems\Contracts\ActionCapabilities;
use App\Ems\Contracts\BallotDesignApplier;
use App\Ems\Contracts\BatchCompiler;
use App\Ems\Contracts\CompilationStore;
use App\Ems\Contracts\ElectionInputVerifier;
use App\Ems\Contracts\ElectionSourceVerifier;
use App\Ems\Contracts\JurisdictionLookup;
use App\Ems\Contracts\JurisdictionStyleResolver;
use App\Ems\Contracts\MountedBallotStyleResolver;
use App\Ems\Contracts\PrecinctCompiler;
use App\Ems\Inputs\ApprovedJurisdictionLookup;
use App\Ems\Inputs\VerifyElectionInputs;
use App\Ems\Obt\ApplyBallotDesign;
use App\Ems\Obt\ResolveJurisdictionBallotStyle;
use Illuminate\Support\ServiceProvider;
use LBHurtado\BallotPdf\Contracts\ObtRenderer;
use LBHurtado\BallotPdf\Infrastructure\Pdf\NodeObtRenderer;
use LBHurtado\ElectionRules\Application\ResolveJurisdictionContests;
use LBHurtado\ElectionRules\Contracts\JurisdictionContestResolver;
use LBHurtado\PhilippineReferenceData\Contracts\ReferenceDatasetRepository;
use LBHurtado\PhilippineReferenceData\Infrastructure\JsonReferenceDatasetRepository;
use LBHurtado\ProjectOfPrecincts\Application\BuildPrecinctPackage;
use LBHurtado\ProjectOfPrecincts\Contracts\PrecinctPackageBuilder;
use LBHurtado\ProjectOfPrecincts\Contracts\ProjectOfPrecinctsSnapshotRepository;
use LBHurtado\ProjectOfPrecincts\Infrastructure\Storage\FilesystemProjectOfPrecinctsSnapshotRepository;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(ElectionSourceVerifier::class, VerifyElectionInputs::class);
        $this->app->bind(JurisdictionStyleResolver::class, ResolveJurisdictionBallotStyle::class);
        $this->app->bind(BallotDesignApplier::class, ApplyBallotDesign::class);
        $this->app->bind(JurisdictionContestResolver::class, ResolveJurisdictionContests::class);
        $this->app->bind(ObtRenderer::class, fn () => new NodeObtRenderer((string) config('ems.obt_node', 'node')));
        $this->app->bind(ElectionInputVerifier::class, VerifyElectionInputs::class);
        $this->app->bind(PrecinctCompiler::class, CompilePrecinctPackage::class);
        $this->app->bind(BatchCompiler::class, CompilePrecinctPackageBatch::class);
        $this->app->bind(CompilationStore::class, PersistCompilationArtifact::class);
        $this->app->bind(JurisdictionLookup::class, ApprovedJurisdictionLookup::class);
        $this->app->bind(MountedBallotStyleResolver::class, ResolveMountedBallotStyle::class);
        $this->app->bind(ActionCapabilities::class, EmsActionCapabilities::class);
        $this->app->bind(PrecinctPackageBuilder::class, BuildPrecinctPackage::class);
        $this->app->bind(ProjectOfPrecinctsSnapshotRepository::class, fn () => new FilesystemProjectOfPrecinctsSnapshotRepository((string) config('ems.pop_root')));
        $this->app->bind(ReferenceDatasetRepository::class, fn () => new JsonReferenceDatasetRepository((string) config('ems.reference_root')));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // National POP snapshots currently require full in-memory hydration.
        if ($limit = config('ems.memory_limit')) {
            ini_set('memory_limit', (string) $limit);
        }
        $seconds = filter_var(config('ems.execution_time_limit'), FILTER_VALIDATE_INT);
        if ($seconds !== false && $seconds > 0 && $seconds <= 300) {
            set_time_limit($seconds);
        }
    }
}
