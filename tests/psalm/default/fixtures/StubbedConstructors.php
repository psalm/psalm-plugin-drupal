<?php // A stub of a class does not hide its constructor: a subclass that has none has unset properties

declare(strict_types=1);

namespace Drupal\example\StubbedConstructors;

use Drupal\Core\Config\Config;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Config\StorageInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\PathProcessor\OutboundPathProcessorInterface;
use Drupal\Core\StringTranslation\TranslationManager;
use Drupal\Core\Url;
use Drupal\Core\Utility\UnroutedUrlAssembler;
use Symfony\Component\HttpFoundation\File\UploadedFile;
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

final class Database extends Connection
{
    protected string $forgotten; // error: PropertyNotSetInConstructor "Database::$forgotten"

    public static function open(array &$connection_options = []): never
    {
        throw new \LogicException();
    }

    public function insert($table, array $options = []): never
    {
        throw new \LogicException();
    }

    public function upsert($table, array $options = []): never
    {
        throw new \LogicException();
    }

    public function schema(): never
    {
        throw new \LogicException();
    }

    public function queryRange($query, $from, $count, array $args = [], array $options = []): never
    {
        throw new \LogicException();
    }

    public function driver(): never
    {
        throw new \LogicException();
    }

    public function databaseType(): never
    {
        throw new \LogicException();
    }

    public function createDatabase($database): never
    {
        throw new \LogicException();
    }

    public function mapConditionOperator($operator): never
    {
        throw new \LogicException();
    }
}

final class Incoming extends Request
{
    protected string $forgotten; // error: PropertyNotSetInConstructor "Incoming::$forgotten"
}

final class Headers extends HeaderBag
{
    protected string $forgotten; // error: PropertyNotSetInConstructor "Headers::$forgotten"
}

final class Upload extends UploadedFile
{
    protected string $forgotten; // error: PropertyNotSetInConstructor "Upload::$forgotten"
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

/** The constructor of Request calls initialize(), so what that sets has a value */
final class Initialized extends Request
{
    protected string $id;
    protected string $label;
    protected string $forgotten; // error: PropertyNotSetInConstructor "Initialized::$forgotten"

    public function initialize(array $query = [], array $request = [], array $attributes = [], array $cookies = [], array $files = [], array $server = [], $content = null): void
    {
        parent::initialize($query, $request, $attributes, $cookies, $files, $server, $content);
        $this->id = 'id';
        $this->setLabel();
    }

    private function setLabel(): void
    {
        $this->label = 'label';
    }
}

/** The same for getName() of UploadedFile */
final class Renamed extends UploadedFile
{
    protected string $suffix;

    protected function getName(string $name): string
    {
        $this->suffix = '.txt';

        return parent::getName($name) . $this->suffix;
    }
}

/** A constructor of its own that does not call that of Request does not call initialize() */
// error: PropertyNotSetInConstructor "Uninitialized::$attributes "
// error: PropertyNotSetInConstructor "Uninitialized::$cookies "
// error: PropertyNotSetInConstructor "Uninitialized::$files "
// error: PropertyNotSetInConstructor "Uninitialized::$headers "
// error: PropertyNotSetInConstructor "Uninitialized::$query "
// error: PropertyNotSetInConstructor "Uninitialized::$request "
// error: PropertyNotSetInConstructor "Uninitialized::$server "
final class Uninitialized extends Request
{
    protected string $id; // error: PropertyNotSetInConstructor "Uninitialized::$id"

    public function __construct()
    {
    }

    public function initialize(array $query = [], array $request = [], array $attributes = [], array $cookies = [], array $files = [], array $server = [], $content = null): void
    {
        $this->id = 'id';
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
