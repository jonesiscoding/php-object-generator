<?php

namespace DevCoding\PhpGenerator\ArrayObject;

use DevCoding\PhpGenerator\Base\NestedPropertyInterface;
use DevCoding\PhpGenerator\Base\NestedPropertyTrait;
use DevCoding\PhpGenerator\Base\ObjectPropertyInterface;
use DevCoding\PhpGenerator\PhpFeatures;
use DevCoding\PhpGenerator\Reflection\ReflectionClassName;
use Nette\PhpGenerator\ClassType;
use Swaggest\JsonSchema\Schema;
use Swaggest\JsonSchema\SchemaContract;

class ObjectCollectionProperty extends ObjectProperty implements ObjectPropertyInterface, NestedPropertyInterface
{
  use NestedPropertyTrait;
  use ArrayBaseTrait;

  // region //////////////////////////////////////////////// Implemented Methods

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
   * @param Schema $schema
   *
   * @return Schema
   */
  public static function getInnerSchema(Schema $schema): Schema
  {
    if ($items = $schema->items ?? null)
    {
      if ($items instanceof Schema)
      {
        return $items;
      }
    }

    throw new \InvalidArgumentException('The given schema must have an "items" attribute that is a separate '.Schema::class);
  }

  public static function validate(SchemaContract $property): Schema
  {
    // Must be a schema
    if (!$property instanceof Schema)
    {
      throw new \InvalidArgumentException('Property must be an instance of Schema');
    }

    if (empty($property->type))
    {
      throw new \InvalidArgumentException('Property type must not be empty.');
    }

    $type = is_scalar($property->type) ? array($property->type) : $property->type;
    if (!in_array(Schema::_ARRAY, $type))
    {
      throw new \InvalidArgumentException('Property type must be an array.');
    }

    if ($items = $property->items ?? null)
    {
      if ($items instanceof Schema)
      {
        parent::validate($items);
        return $property;
      }
    }

    throw new \InvalidArgumentException('Property schema must specify an "items" attribute with a schema.');
  }

  public static function getClassFromSchema(Schema $schema)
  {
    return !empty($schema->{'x-php-class'}) ? new ReflectionClassName($schema->{'x-php-class'}) : null;
  }


  // endregion ///////////////////////////////////////////// End Implemented Methods

  /**
   * @param Schema $property
   * @param string $name
   * @param bool   $optional
   */
  protected function __construct(Schema $property, string $name, bool $optional)
  {
    $this->outer = $property;

    try
    {
      $inner = static::getInnerSchema($property);
    }
    catch(\InvalidArgumentException $e)
    {
      throw $e;
    }

    parent::__construct($inner, $name, $optional);

    $this->type = 'array';
  }

  /**
   * @param ClassType $ClassType
   *
   * @return void
   */
  public function configureClass(ClassType $ClassType)
  {
    $this->getDefaultsProperty($ClassType);
    if (!empty($this->schema->description))
    {
      $ClassType->addComment('Object class representing data with the following description: '.$this->schema->description);
    }
  }

  /**
   * @param ClassType $ClassType
   *
   * @return void
   */
  public function configureConstructor(ClassType $ClassType)
  {
    $var         = $this->getVar();
    $setterName  = 'set' . $this->name->pascal();
    $Constructor = $this->getConstructor($ClassType);
    $Constructor->addBody(sprintf('%s$%s = $array["%s"] ?? $this->_defaults["%s"] ?? null;', "\n", $var, $this->name, $this->name));

    if ($this->class instanceof ReflectionClassName)
    {
      $Constructor->addBody(sprintf(
        '$%s = is_array($%s) ? array_map(function($v) { return new %s($v); }, $%s) : $%s;',
        $var,
        $var,
        $this->class->getShortName(),
        $var,
        $var
      ));
    }

    $Constructor->addBody(sprintf('$this->%s($%s);', $setterName, $var));
  }

  /**
   * @param ClassType $ClassType
   *
   * @return void
   */
  public function configureProperty(ClassType $ClassType)
  {
    $null = $this->isNullable() ? '|null' : '';

    if ($this->class instanceof ReflectionClassName)
    {
      $comment = sprintf('@property %s[]%s $%s', $this->class->getShortName(), $null, $this->getVar());
    }
    else
    {
      $comment = sprintf('@property array%s $%s', $null, $this->getVar());
    }

    $ClassType->addComment($comment);

    $hasDirectDefault    = $this->schema->hasDefault();
    $hasInheritedDefault = $this->getOuter()->hasDefault();
    if ($hasDirectDefault || $hasInheritedDefault)
    {
      if ($hasDirectDefault)
      {
        $default = array($this->schema->getDefault());
      }
      else
      {
        $default = $this->getOuter()->getDefault();
      }

      $this->addDefaultValue($ClassType, $this->name, $default);
    }
  }

  /**
   * @param ClassType $ClassType
   *
   * @return void
   */
  public function configureSetter(ClassType $ClassType)
  {
    $var    = $this->getVar();
    $Setter = $this->getSetter($ClassType);
    $Param  = $this->getParameterFromMethod($Setter, $var);

    if ($this->isStronglyTyped())
    {
      $Param->setType($this->type);
    }

    if ($this->isNullableType())
    {
      $Param->setNullable(true);
    }
    elseif ($this->isImplicitNullable())
    {
      $Param->setDefaultValue(null);
    }

    // Body
    $Setter->addBody(sprintf('$this->offsetSet(\'%s\', $%s);', $this->name, $var));

    // PhpDoc
    if ($description = $this->getOuter()->description ?? null)
    {
      $Setter->addComment($description);
    }
    elseif ($description = $this->getSchema()->description ?? null)
    {
      $Setter->addComment('Collection of objects with the description: '.$description);
    }

    $null = $this->isNullable() ? '|null' : '';
    if ($this->class instanceof ReflectionClassName)
    {
      $Setter->addComment(sprintf('@param %s[]%s $%s', $this->class->getShortName(), $null, $var));
    }
    else
    {
      $Setter->addComment(sprintf('@param %s%s $%s', $this->type, $null, $var));
    }
  }

  /**
   * @return bool
   */
  public function isStronglyTyped(): bool
  {
    if ($this->optional)
    {
      return PhpFeatures::isNullableBuiltins() || PhpFeatures::isImplicitNullable();
    }

    return true;
  }

  public function isImplicitNullable(): bool
  {
    if ($this->optional)
    {
      return !PhpFeatures::isNullableBuiltins() && PhpFeatures::isImplicitNullable();
    }

    return false;
  }

  /**
   * @return bool
   */
  public function isNullableType(): bool
  {
    if ($this->optional)
    {
      return PhpFeatures::isNullableBuiltins();
    }

    return false;
  }

  /**
   * @return bool
   */
  public function isNullable(): bool
  {
    return $this->isNullableType() || $this->isImplicitNullable();
  }
}
