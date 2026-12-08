<?php

namespace App\Ems\Capabilities;

use App\Ems\Contracts\ActionCapabilities;

final class EmsActionCapabilities implements ActionCapabilities
{
    public function all(): array
    {
        return [
            new ActionCapability('define-election', 'Define election', ['read-configured-identity'], 'ElectionInputVerifier', 'Election editing, dates and language commissioning are unavailable.'),
            new ActionCapability('organize-jurisdictions', 'Organize voting jurisdictions', ['read-approved-snapshot', 'lookup-cluster', 'lookup-precinct'], 'JurisdictionLookup', 'Imports and approval ceremonies are not exposed by this EMS scaffold.'),
            new ActionCapability('register-contests-candidates', 'Register contests and candidates', ['read-registries', 'validate-compatibility'], 'ElectionInputVerifier', 'Editing and source candidate ingestion are unavailable.'),
            new ActionCapability('resolve-ballot-styles', 'Resolve ballot styles', ['bind-mounted-style', 'resolve-jurisdiction-content'], 'MountedBallotStyleResolver; JurisdictionStyleResolver', 'Explicit source-backed assignments required; no inferred nationwide jurisdiction coverage.'),
            new ActionCapability('generate-obts', 'Design and generate OBTs', ['apply-versioned-bdt', 'generate-review-bundle', 'preview-obt'], 'BallotDesignApplier; ObtRenderer; GenerateJurisdictionObt; ReviewObtWorkflow', 'One structured prototype BDT; no visual design editor, uploaded backgrounds or commissioned OBT distribution.'),
            new ActionCapability('review-approve', 'Review and approve', ['read-pop-approval', 'approve-obt-local', 'bind-approved-obt'], 'ElectionInputVerifier; ReviewObtWorkflow', 'Local operator attestation only; no authenticated official commissioning authority.'),
            new ActionCapability('manage-ballot-production', 'Manage ballot production', [], null, 'Serial allocation, FTS production, replacement and reprint accounting are unavailable.'),
            new ActionCapability('configure-devices-operators', 'Configure devices and operators', [], null, 'No device or election-role provisioning; local login is not election-role authorization.'),
            new ActionCapability('configure-reports-destinations', 'Configure reports and destinations', [], null, 'Existing geographic/reference display is not an approved routing or report configuration service.'),
            new ActionCapability('commission-export', 'Commission and export', ['compile-precinct', 'compile-cluster', 'compile-batch'], 'PrecinctCompiler; BatchCompiler', 'Prepared JSON artifacts only; no signing, encryption, or commissioning.'),
            new ActionCapability('manage-changes', 'Manage changes', [], null, 'Dependency-driven amendment, regeneration and supersession are unavailable.'),
            new ActionCapability('account-audit', 'Account and audit', ['record-compilation-manifest'], 'CompilationStore', 'Compilation reports only; no comprehensive audit, custody, backup or media accounting.'),
        ];
    }

    public function requireOperation(string $action, string $operation): ActionCapability
    {
        foreach ($this->all() as $capability) {
            if ($capability->id === $action && in_array($operation, $capability->operations, true)) {
                return $capability;
            }
        }
        throw new CapabilityUnavailable("EMS operation is unavailable: {$action}.{$operation}");
    }
}
