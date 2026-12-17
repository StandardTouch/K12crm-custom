<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** An AI feature is switched off for the school. Shown as a notice, not a bare 403. */
class FeatureOff extends HttpException
{
    public function __construct(public readonly string $feature)
    {
        parent::__construct(403, 'This AI feature is switched off for the school: '.$feature);
    }
}
