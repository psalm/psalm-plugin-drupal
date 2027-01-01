<?php // A validator reads the public properties of a constraint of core

declare(strict_types=1);

namespace Drupal\Core\Validation;

use Symfony\Component\Validator\Constraint;

final class GuestConstraint extends Constraint
{
    public string $message = 'The guest is unknown.';

    public static string $forgotten = ''; // error: PossiblyUnusedProperty "GuestConstraint::$forgotten"
}
