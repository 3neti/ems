<?php

return [
    'sinipian_rehearsal_root' => storage_path('app/ems/rehearsals/sinipian'),
    'sinipian_voting_worker' => env('EMS_SINIPIAN_VOTING_WORKER', resource_path('ems/sinipian-voting.php')),
    'sinipian_voting_inputs' => env('EMS_SINIPIAN_VOTING_INPUTS', storage_path('app/ems/rehearsals/sinipian/voting-inputs.json')),
    'sinipian_voting_php' => env('EMS_SINIPIAN_VOTING_PHP'),
    'access_mode' => env('EMS_ACCESS_MODE', 'legacy'),
    'electoral_source_root' => env('EMS_ELECTORAL_SOURCE_ROOT', storage_path('app/ems-inputs/electoral-sources')),
    'obt_review_root' => env('EMS_OBT_REVIEW_ROOT', storage_path('app/ems/obt-reviews')),
    'obt_node' => env('EMS_OBT_NODE', 'node'),
    'input_sets' => [
        'sinipian-historical-demo' => [
            'label' => 'Sinipian historical demonstration',
            'election_id' => '2025NLE',
            'cluster_id' => '10270021',
            'root' => storage_path('app/ems-inputs/sinipian-historical'),
        ],
    ],
    'reference_demo' => [
        'bundle' => storage_path('app/ems-inputs/sinipian-full-face'),
        'python' => env('EMS_REFERENCE_DEMO_PYTHON', 'python3'),
        'tool_path' => env('EMS_REFERENCE_DEMO_PATH'),
        'runner' => base_path('vendor/3neti/ballot-pdf/renderer/run-bdt-scenario.py'),
    ],
    'reference_ballot_faces' => [
        '2025NLE' => [
            '10270021' => [
                'label' => 'Sinipian, Santa Teresita',
                'path' => storage_path('app/ems-inputs/ballot-faces/sinipian-10270021-demo.pdf'),
                'sha256' => '6f852149f41feec9c0c98896eb935761e1e60b5dd85eea89e82efa7f37da43e0',
                'page_sha256' => [
                    1 => '6020381d2fed55f50fee78c87d88f8e18140cad78c193b4eafd20d8d18949368',
                    2 => '69c7150798f251be194a9bbe9cd35621efc5404031be8d53ae22d5c3e5eb1d4b',
                ],
            ],
        ],
    ],
    'memory_limit' => env('EMS_MEMORY_LIMIT'),
    'execution_time_limit' => env('EMS_EXECUTION_TIME_LIMIT'),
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
