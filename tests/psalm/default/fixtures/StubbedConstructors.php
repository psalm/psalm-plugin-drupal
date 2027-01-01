<?php // A stub of a class does not hide its constructor: a subclass that has none has unset properties

declare(strict_types=1);

namespace Drupal\example\StubbedConstructors;

use Drupal\Core\Config\Config;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Config\StorageInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\PathProcessor\OutboundPathProcessorInterface;
use Drupal\Core\StringTranslation\TranslationManager;
use Drupal\Core\Url;
use Drupal\Core\Utility\UnroutedUrlAssembler;
use Symfony\Component\HttpFoundation\HeaderBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

final class Link extends Url
{
    protected string $forgotten; // error: PropertyNotSetInConstructor "Link::$forgotten"
}

final class Assembler extends UnroutedUrlAssembler
{
    protected string $forgotten; // error: PropertyNotSetInConstructor "Assembler::$forgotten"
}

final class Settings extends Config
{
    protected string $forgotten; // error: PropertyNotSetInConstructor "Settings::$forgotten"
}

final class FrozenSettings extends ImmutableConfig
{
    protected string $forgotten; // error: PropertyNotSetInConstructor "FrozenSettings::$forgotten"
}

final class Translations extends TranslationManager
{
    protected string $forgotten; // error: PropertyNotSetInConstructor "Translations::$forgotten"
}

final class Headers extends HeaderBag
{
    protected string $forgotten; // error: PropertyNotSetInConstructor "Headers::$forgotten"
}

/** The stub of Request has no constructor, as the real one calls initialize(), which gives this property a value */
final class Initialized extends Request
{
    protected string $id;

    public function initialize(array $query = [], array $request = [], array $attributes = [], array $cookies = [], array $files = [], array $server = [], $content = null): void
    {
        parent::initialize($query, $request, $attributes, $cookies, $files, $server, $content);
        $this->id = 'id';
    }
}

final class FrontLink extends Url
{
    protected string $label;

    public function __construct()
    {
        parent::__construct('<front>');
        $this->label = 'front';
    }
}

final class OwnAssembler extends UnroutedUrlAssembler
{
    protected string $label;

    public function __construct(RequestStack $stack, OutboundPathProcessorInterface $processor)
    {
        parent::__construct($stack, $processor);
        $this->label = 'own';
    }
}

final class OwnSettings extends Config
{
    protected string $label;

    public function __construct(StorageInterface $storage, EventDispatcherInterface $dispatcher, TypedConfigManagerInterface $typed)
    {
        parent::__construct('example.settings', $storage, $dispatcher, $typed);
        $this->label = 'own';
    }
}
