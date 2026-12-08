<?php

namespace App\Ems\Obt;

use App\Ems\Contracts\BallotDesignApplier;
use LBHurtado\BallotPdf\Domain\Obt\BallotDesignTemplate;
use LBHurtado\BallotPdf\Domain\Obt\ObtDefinition;

final readonly class ApplyBallotDesign implements BallotDesignApplier
{
    public function execute(ResolvedObtStyle $style, ?BallotDesignTemplate $design = null): ResolvedObtStyle
    {
        $definition = $style->definition;

        return new ResolvedObtStyle(new ObtDefinition(
            $definition->electionId, $definition->styleId, $definition->label,
            $definition->contests, $definition->demonstration,
            $design ?? $definition->design ?? BallotDesignTemplate::santaTeresita(),
            $definition->electionTitle,
        ), $style->evidence);
    }
}
