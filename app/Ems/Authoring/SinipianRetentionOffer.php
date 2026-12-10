<?php

namespace App\Ems\Authoring;

final class SinipianRetentionOffer
{
    public function forReconciliation(array $report): ?array
    {
        if (($report['mode'] ?? null) !== 'demonstration'
            || ($report['status'] ?? null) !== 'reconciled'
            || ($report['cluster_id'] ?? null) !== '10270021'
            || empty($report['references']['ccs_receipt'])) {
            return null;
        }

        return [
            'mode' => 'preview_only',
            'default' => 'keep_all',
            'full_turnout_benchmark' => [
                'ballots' => 565,
                'observed_mib' => 1993,
                'temporary_mib' => 1327,
                'recommended_free_gib' => 3,
            ],
            'options' => [
                ['id' => 'keep_all', 'can_rescan_all_ballots' => true, 'requires_verified_export' => false],
                ['id' => 'temporary_only', 'can_rescan_all_ballots' => true, 'requires_verified_export' => true],
                ['id' => 'summary_only', 'can_rescan_all_ballots' => false, 'requires_verified_export' => true],
            ],
        ];
    }
}
