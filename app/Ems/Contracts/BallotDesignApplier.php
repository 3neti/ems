<?php

namespace App\Ems\Contracts;

use App\Ems\Obt\ResolvedObtStyle;
use LBHurtado\BallotPdf\Domain\Obt\BallotDesignTemplate;

interface BallotDesignApplier
{
    public function execute(ResolvedObtStyle $style, ?BallotDesignTemplate $design = null): ResolvedObtStyle;
}
