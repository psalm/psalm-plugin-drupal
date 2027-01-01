<?php // A local copy is used when a numeric item of it is all that is read

declare(strict_types=1);

namespace Drupal\example\Plugin\views\filter;

use Drupal\views\Plugin\views\filter\FilterPluginBase;

final class Range extends FilterPluginBase
{
    /** @var array{min: numeric-string} */
    public $value = ['min' => '0'];

    #[\Override]
    public function adminSummary(): string
    {
        $range = $this->value;
        $summary = 'from ' . $range['min'];

        return $summary;
    }
}
