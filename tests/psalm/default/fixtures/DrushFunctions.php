<?php // Without Drush in the project, its functions stay unknown

declare(strict_types=1);

namespace DrushFunctions;

function withoutDrush(): void
{
    dt('Done.'); // error: UndefinedFunction "Function DrushFunctions\dt does not exist, consider enabling the allFunctionsGlobal config option if scanning legacy codebases"
}
