<?php

namespace App\Ems\Authoring;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use LBHurtado\BallotPdf\Domain\Obt\BallotDesignTemplate;
use LBHurtado\BallotPdf\Support\CanonicalJson;
use RuntimeException;

final readonly class BallotDesignVersions
{
    public function __construct(private AuthoringStore $store) {}

    private function versions(string $election): \Illuminate\Database\Query\Builder
    {
        return DB::table('ems_ballot_design_versions')->where('election_id', $election);
    }

    public function choices(string $election): array
    {
        $choices = [BallotDesignTemplate::santaTeresita()->identity()];
        foreach ($this->versions($election)->orderBy('sequence')->get() as $row) {
            $choices[] = $this->read($row)->identity();
        }

        return $choices;
    }

    public function find(string $election, string $hash): ?BallotDesignTemplate
    {
        $base = BallotDesignTemplate::santaTeresita();
        if ($base->hash() === $hash) {
            return $base;
        }
        $row = $this->versions($election)->where('sha256', $hash)->first();

        return $row ? $this->read($row) : null;
    }

    private function read(object $row): BallotDesignTemplate
    {
        $design = BallotDesignTemplate::fromArray(json_decode($row->definition, true, 512, JSON_THROW_ON_ERROR));
        if ($design->hash() !== $row->sha256 || $design->identity()['version'] !== '1.0.'.$row->sequence) {
            throw new RuntimeException('Stored ballot design does not match its identity.');
        }

        return $design;
    }

    public function append(User $user, string $election, string $parent, string $color): void
    {
        $this->store->authorize($user, $election, 'create');
        DB::transaction(function () use ($user, $election, $parent, $color): void {
            if (! DB::table('ems_elections')->where('code_hash', hash('sha256', $election))->lockForUpdate()->first()) {
                throw new RuntimeException('Create an election revision before saving a ballot design.');
            }
            $definition = ($this->find($election, $parent) ?? throw new RuntimeException('Select an available parent design.'))->toArray();
            if (($definition['contest']['background'] ?? null) === $color) {
                throw new RuntimeException('Choose a different contest heading color.');
            }
            $sequence = (int) $this->versions($election)->max('sequence') + 1;
            $definition['version'] = '1.0.'.$sequence;
            $definition['contest']['background'] = $color;
            $design = BallotDesignTemplate::fromArray($definition);
            $this->versions($election)->insert([
                'election_id' => $election, 'sequence' => $sequence, 'sha256' => $design->hash(), 'parent_sha256' => $parent,
                'definition' => CanonicalJson::encode($design->toArray()), 'created_by' => $user->id, 'created_at' => now(),
            ]);
            $this->store->event($user, $election, 'bdt.version_created', ['bdt' => $design->identity(), 'parent_sha256' => $parent]);
        });
    }
}
