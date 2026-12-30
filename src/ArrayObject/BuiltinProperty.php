<?php

namespace DevCoding\PhpGenerator\ArrayObject;

use DevCoding\PhpGenerator\Base\Property;
use DevCoding\PhpGenerator\PhpFeatures;
use DevCoding\PhpGenerator\Reflection\ReflectionString;
use Nette\PhpGenerator\ClassType;
use Swaggest\JsonSchema\Schema;
use Swaggest\JsonSchema\SchemaContract;

/**
 */
class BuiltinProperty extends Property
{
  use ArrayBaseTrait;

  /**
   * @param SchemaContract $property
   * @param string         $name
   * @param bool           $optional
   *
   * @return BuiltinProperty|null
   */
  public static function tryFrom(SchemaContract $property, string $name, bool $optional = false)
  {
    return parent::tryFrom($property, $name, $optional);
  }

  public static function validate(SchemaContract $property): Schema
  {
    // Must be a schema
    if (!$property instanceof Schema)
    {
      throw new \InvalidArgumentException('The given object must be a full '.Schema::class. ' instance.');
    }

    if (empty($property->type))
    {
      throw new \InvalidArgumentException('The given schema must have a type.');
    }

    $type = is_scalar($property->type) ? array($property->type) : $property->type;
    if (in_array(Schema::OBJECT, $type))
    {
      throw new \InvalidArgumentException('Schemas with object types are not valid for '.static::class);
    }

    if (in_array(Schema::_ARRAY, $type) && isset($property->items) && $property->items instanceof Schema)
    {
      ObjectProperty::validate($property->items);

      throw new \InvalidArgumentException('An array schema must not include "items" to validate as a '.static::class);
    }

    return $property;
  }

  protected function __construct(Schema $property, string $name, bool $optional)
  {
    if ($type = $property->type ?? null)
    {
      $type = $this->normalizeType($type, $optional);
    }

    parent::__construct($property, $name, $optional);

    $this->type = $type;
  }

  protected function normalizeType($type, &$optional = false)
  {
    if (is_array($type))
    {
      foreach($type as $i => $t)
      {
        if ('null' === $t)
        {
          $optional = true;
          unset($type[$i]);
        }
        else
        {
          $type[$i] = $this->normalizeType($t);
        }
      }

      return 1 === count($type) ? reset($type) : array_values($type);
    }

    switch($type)
    {
      case Schema::INTEGER:
        return 'int';
      case Schema::NUMBER:
        return 'float';
      case Schema::BOOLEAN:
        return 'bool';
      case Schema::STRING:
        return 'string';
      case Schema::_ARRAY:
        return 'array';
      case Schema::OBJECT:
        return 'object';
      default:
        return $type;
    }
  }

  public function configureClass(ClassType $ClassType)
  {
    $this->getDefaultsProperty($ClassType);
    if (!empty($this->schema->description))
    {
      $ClassType->addComment($this->schema->description);
    }
  }

  public function configureConstructor(ClassType $ClassType)
  {
    $Constructor = $this->getConstructor($ClassType);

    $sName = $this->getSetter($ClassType)->getName();

    $Constructor->addBody(sprintf('$this->%s($array["%s"] ?? $this->_defaults["%s"] ?? null);', $sName, $this->name, $this->name));
  }

  public function configureProperty(ClassType $ClassType)
  {
    // In array based objects, we don't use actual properties.
    // instead add  @property comment
    $type = is_array($this->type) ? $this->type : array($this->type);
    if ($this->isNullable())
    {
      $type[] = 'null';
    }


    $comment = sprintf('@property %s $%s (%s)', implode('|', $type), $this->getVar(), $this->name);

    if ($this->schema->hasDefault())
    {
      $comment .= sprintf(' [default: %s]', $this->schema->default);
    }

    $ClassType->addComment($comment);

    // Handle default value cache
    if ($this->schema->hasDefault())
    {
      $this->addDefaultValue($ClassType, $this->name, $this->schema->getDefault());
    }
  }

  public function configureSetter(ClassType $ClassType)
  {
    $camel  = $this->getVar();
    $Setter = $this->getSetter($ClassType);
    $Param  = $this->getParameterFromMethod($Setter, $camel);
    $type   = is_array($this->type) ? $this->type : array($this->type);

    if (!empty($type) && $this->isStronglyTyped() && 1 === count($type))
    {
      $Param->setType(reset($type));
    }

    // Nullable Param
    if ($this->isNullable() && PhpFeatures::isNullableBuiltins())
    {
      $Param->setNullable(true);
    }
    elseif ($this->isNullable() && PhpFeatures::isImplicitNullable())
    {
      $Param->setDefaultValue(null);
    }
    elseif ($this->optional)
    {
      $Param->setDefaultValue(null);
    }

    // Body
    $Setter->addBody(sprintf('$this->offsetSet(\'%s\', $%s);', $this->name, $camel));

    // PhpDoc
    if ($this->schema->description)
    {
      $Setter->addComment($this->schema->description);
    }

    $null = $this->isNullable() ? '|null' : '';

    $Setter->addComment(sprintf('@param %s%s $%s', implode('|', $type), $null, $camel));
  }

  public function getDefault()
  {
    if ($this->schema->hasDefault())
    {
      return $this->schema->default;
    }

    if ($this->isNullable())
    {
      if(!PhpFeatures::isNullableBuiltins() && PhpFeatures::isImplicitNullable())
      {
        return null;
      }
    }

    throw new \LogicException('No default value');
  }

  public function method(ReflectionString $string, $prefix = ReflectionString::GET)
  {
    return sprintf('%s%s', $prefix, $string->pascal());
  }

  public function isStronglyTyped(): bool
  {
    if ('object' === $this->type && !PhpFeatures::isObjectType())
    {
      return false;
    }

    if ($this->optional)
    {
      return $this->isNullableType() || $this->isImplicitNullable();
    }

    return true;
  }

  public function isNullableType(): bool
  {
    if ($this->optional)
    {
      return PhpFeatures::isNullableBuiltins();
    }

    return false;
  }

  public function isImplicitNullable(): bool
  {
    if ($this->optional)
    {
      return !PhpFeatures::isNullableBuiltins() && PhpFeatures::isImplicitNullable();
    }

    return false;
  }
}
