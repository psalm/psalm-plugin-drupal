<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Config;

enum ValueType
{
    case String;
    case Integer;
    case Float;
    case Boolean;
    case Mapping;
    case Sequence;
}
