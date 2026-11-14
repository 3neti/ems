<?php

return [
    'election_id' => env('EMS_ELECTION_ID', '2025NLE'),
    'pop_root' => env('EMS_POP_ROOT', storage_path('app/ems-inputs/pop')),
    'rules_root' => env('EMS_RULES_ROOT', storage_path('app/ems-inputs/rules')),
    'candidate_root' => env('EMS_CANDIDATE_ROOT', storage_path('app/ems-inputs/candidates')),
    'reference_root' => env('EMS_REFERENCE_ROOT', storage_path('app/ems-inputs/reference')),
    'reference_dataset' => env('EMS_REFERENCE_DATASET', 'philippine-geography'),
    'reference_version' => env('EMS_REFERENCE_VERSION', '2026.3'),
    'obt_root' => env('EMS_OBT_ROOT', storage_path('app/ems-inputs/obt')),
    'output_root' => env('EMS_OUTPUT_ROOT', storage_path('app/ems/compilations')),
    'operator_token' => env('EMS_OPERATOR_TOKEN'),
];
