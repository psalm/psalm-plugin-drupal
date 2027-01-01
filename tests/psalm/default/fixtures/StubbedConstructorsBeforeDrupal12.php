<?php // Before Drupal 12, the parameters of these constructors have names with underscores

declare(strict_types=1);

// psalm-tester: requires drupal/core <12

namespace StubbedConstructorsBeforeDrupal12;

use Drupal\Core\Config\Config;
use Drupal\Core\Config\StorageInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\PathProcessor\OutboundPathProcessorInterface;
use Drupal\Core\Url;
use Drupal\Core\Utility\UnroutedUrlAssembler;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

function named(RequestStack $stack, OutboundPathProcessorInterface $processor, StorageInterface $storage, EventDispatcherInterface $dispatcher, TypedConfigManagerInterface $typed): void
{
    new Url(route_name: '<front>', route_parameters: []);
    new UnroutedUrlAssembler(request_stack: $stack, path_processor: $processor);
    new Config(name: 'system.site', storage: $storage, event_dispatcher: $dispatcher, typed_config: $typed);
    new Url(route_name: '<front>', routeParameters: []); // error: InvalidNamedArgument "routeParameters"
}
