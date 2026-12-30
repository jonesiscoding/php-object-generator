<?php

namespace DevCoding\PhpGenerator\Base;

use DevCoding\PhpGenerator\Reflection\ReflectionString;
use Nette\PhpGenerator\ClassType;
use Nette\PhpGenerator\Method;
use Swaggest\JsonSchema\Schema;
use Swaggest\JsonSchema\SchemaContract;

abstract class Property
{
  /** @var Schema */
  public $schema;
  /** @var string */
  public $type;
  /** @var bool */
  public $optional;

  /** @var ReflectionString */
  public $name;

  /**
   * @param SchemaContract $property
   * @param string         $name
   * @param bool           $optional
   *
   * @return static|null
   */
  public static function tryFrom(SchemaContract $property, string $name, bool $optional = false)
  {
    try
    {
      return static::from($property, $name, $optional);
    }
    catch(\InvalidArgumentException $e)
    {
      return null;
    }
  }

  /**
   * @param SchemaContract $property
   * @param string         $name
   * @param bool           $optional
   *
   * @return static
   * @throws \InvalidArgumentException If the object cannot be constructed from the given argumetns
   *
   */
  public static function from(SchemaContract $property, string $name, bool $optional = false): self
  {
    return new static(static::validate($property), $name, $optional);
  }

  public static function is(SchemaContract $schemaContract): bool
  {
    try
    {
      static::validate($schemaContract);

      return true;
    }
    catch(\InvalidArgumentException $e)
    {
      return false;
    }
  }

  protected function __construct(Schema $schema, string $name, bool $optional = false)
  {
    $this->schema   = $schema;
    $this->name     = new ReflectionString($name);
    $this->optional = $optional;
  }

  /**
   * @param SchemaContract $property
   *
   * @return Schema
   * @throws \InvalidArgumentException If the object cannot be validated from the given arguments
   */
  abstract public static function validate(SchemaContract $property): Schema;

  /**
   * Must add code which configures this property on instantiation to the __constructor method in the ClassType object.
   * The object for the __constructor should be retrieved via this object's getConstructor method to ensure it exists.
   *
   * @param ClassType $ClassType
   *
   * @return void
   */
  abstract public function configureConstructor(ClassType $ClassType);

  /**
   * @param ClassType $ClassType
   *
   * @return void
   */
  abstract public function configureSetter(ClassType $ClassType);

  /**
   * @param ClassType $ClassType
   *
   * @return void
   */
  abstract public function configureProperty(ClassType $ClassType);

  /**
   * @param ClassType $ClassType
   *
   * @return void
   */
  abstract public function configureClass(ClassType $ClassType);

  abstract public function isStronglyTyped(): bool;

  abstract public function isNullableType(): bool;

  abstract public function isImplicitNullable(): bool;

  /**
   * @return bool
   */
  public function isNullable(): bool
  {
    return $this->isNullableType() || $this->isImplicitNullable();
  }

  /**
   * Returns a variable name for this property, without $ prefix
   *
   * @param bool $prefix
   *
   * @return string
   */
  public function getVar(bool $prefix = false): string
  {
    return $prefix ? sprintf('$%s', $this->name->camel()) : $this->name->camel();
  }

  protected function getProperty(ClassType $ClassType): Property
  {
    throw new \LogicException("Properties cannot be added directly when using ArrayObject based objects.");
  }

  protected function getSetter(ClassType $class): Method
  {
    $setName = sprintf('set%s', $this->name->pascal());
    if (!$class->hasMethod($setName))
    {
      $setter = $class->addMethod($setName)->setProtected();
    }
    else
    {
      $setter = $class->getMethod($setName);
    }

    return $setter;
  }

  protected function getConstructor(ClassType $class): Method
  {
    if (!$class->hasMethod('__construct'))
    {
      $constructor = $class->addMethod('__construct');
      $constructor->addParameter('array')->setType('array');
    }
    else
    {
      $constructor = $class->getMethod('__construct');
    }

    return $constructor;
  }

  /**
   * @param Method                       $method
   * @param ReflectionString|string|null $name
   *
   * @return \Nette\PhpGenerator\Parameter
   */
  protected function getParameterFromMethod(Method $method, $name = null)
  {
    $name   = $name ?? $this->name->camel();
    $params = $method->getParameters();
    foreach($params as $param)
    {
      if ($param->getName() === (string) $name)
      {
        return $param;
      }
    }

    return $method->addParameter($name);
  }
}
