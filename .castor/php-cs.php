<?php
declare(strict_types=1);

namespace qa\cs;

use Castor\Attribute\AsTask;

use function Castor\context;
use function Castor\exit_code;

#[AsTask(description: 'Run php cs fixer', aliases: ['cs'])]
function cs(bool $fix = false): int
{
    $command = 'check';
    if ($fix) {
        $command = 'fix';
    }

    return exit_code(
        'composer run cs '.$command,
        context: context()->withEnvironment(['PHP_CS_FIXER_IGNORE_ENV' => 1])
    );
}