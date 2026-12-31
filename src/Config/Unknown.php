<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Config;

/**
 * Why the schema does not tell what a configuration object has under a key
 */
enum Unknown
{
    /** The object has no schema, for example because its module is not in the project */
    case Object;

    /** The object has a schema, and no file has the key. A module can add it in `hook_config_schema_info_alter()` */
    case Key;

    /** The type depends on other values (`block.settings.[%parent.plugin]`), or the schema leaves it open (`ignore`) */
    case Type;
}
