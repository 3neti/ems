<?php

namespace App\Ems\Obt;

use LBHurtado\BallotPdf\Domain\Obt\ObtDefinition;

final readonly class ResolvedObtStyle
{
    public function __construct(public ObtDefinition $definition, public array $evidence) {}
}
