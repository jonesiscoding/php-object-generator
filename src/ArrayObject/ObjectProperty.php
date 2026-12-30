<?php

namespace DevCoding\PhpGenerator\ArrayObject;

use DevCoding\PhpGenerator\Base\ObjectPropertyInterface;
use DevCoding\PhpGenerator\Base\Property;
use DevCoding\PhpGenerator\Reflection\ReflectionClassName;
use DevCoding\PhpGenerator\Reflection\ReflectionString;
use Nette\PhpGenerator\ClassType;
use Swaggest\JsonSchema\Schema;
use Swaggest\JsonSchema\SchemaContract;
use DevCoding\PhpGenerator\PhpFeatures;

class ObjectProperty extends Property implements ObjectPropertyInterface
{
  use ArrayBaseTrait;

  /** @var ReflectionClassName|null */
  protected $class;

  /** @var Property[] */
  protected $properties;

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
    if (!in_array(Schema::OBJECT, $type))
    {
      throw new \InvalidArgumentException('Schemas must of the type "object" to validate as '.static::class);
    }

    if (!empty($property->additionalProperties) && $property->additionalProperties instanceof Schema)
    {
      throw new \InvalidArgumentException('An object schema may not include any additional schema in the "additionalProperties" key to validate as a '.static::class);
    }

    return $property;
  }

  /**
   * @param Schema $schema
   *
   * @return ReflectionClassName|null
   */
  public static function getClassFromSchema(Schema $schema)
  {
    try
    {
      $class = get_called_class();
      if (method_exists($class, 'getInnerSchema'))
      {
        try
        {
          $schema = $class::getInnerSchema($schema);
        }
        catch(\Exception $e)
        {
          throw $e;
        }
      }


      return !empty($schema->{'x-php-class'}) ? new ReflectionClassName($schema->{'x-php-class'}) : null;
    }
    catch(\InvalidArgumentException $e)
    {
      return null;
    }
  }

  protected function __construct(Schema $property, string $name, bool $optional)
  {
    parent::__construct($property, $name, $optional);

    if ($class = static::getClassFromSchema($property))
    {
      $this->class = $class;
      $this->type  = $this->class;
    }
    else
    {
      $this->class = null;
      $this->type  = 'object';
    }
  }

  public function getSchema(): Schema
  {
    return $this->schema;
  }

  /**
   * @return Property[]
   */
  public function getProperties(): array
  {
    $required = $this->getSchema()->required ?? array();
    if (!isset($this->properties))
    {
      foreach($this->getSchema()->properties as $n => $p)
      {
        $opt = !in_array($n, $required);
        try
        {
          if (ObjectCollectionProperty::is($p))
          {
            $this->properties[$n] = ObjectCollectionProperty::from($p, $n, $opt);
          }
          elseif (ObjectMapProperty::is($p))
          {
            $this->properties[$n] = ObjectMapProperty::from($p, $n, $opt);
          }
          elseif (ObjectProperty::is($p))
          {
            $this->properties[$n] = ObjectProperty::from($p, $n, $opt);
          }
          else
          {
            $this->properties[$n] = BuiltinProperty::from($p, $n, $opt);
          }
        }
        catch(\Throwable $e)
        {
          throw new \InvalidArgumentException("An object for the '.$n.' property could not be instantiated", 0, $e);
        }

      }
    }

    return $this->properties;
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
    $var         = $this->getVar();
    $setterName  = 'set'.$this->name->pascal();

    $Constructor->addBody(sprintf('%s$%s = $array["%s"] ?? $this->_defaults["%s"] ?? null;', "\n", $var, $this->name, $this->name));

    if ($this->class instanceof ReflectionClassName)
    {
      $objName = $this->getClass()->getShortName();
      $Constructor->addBody(sprintf(
        '$this->%s(!isset($%s) || $%s instanceof %s ? $%s : new %s($%s);',
        $setterName,
        $var,
        $var,
        $objName,
        $var,
        $objName,
        $var
      ));
    }
    else
    {
      $Constructor->addBody(sprintf('$this->%s($%s ? (object) $%s : $%s);', $setterName, $var, $var, $var));
    }
  }

  public function configureProperty(ClassType $ClassType)
  {
    // In array based objects, we don't use actual properties.
    // instead add  @property comment
    $null    = $this->isNullable() ? '|null' : '';
    $type    = $this->class instanceof ReflectionClassName ? $this->class->getShortName() : $this->type;
    $comment = sprintf('@property %s%s $%s (%s)', $type, $null, $this->getVar(), $this->name);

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
    $var    = $this->getVar();
    $Setter = $this->getSetter($ClassType);
    $Param  = $this->getParameterFromMethod($Setter, $this->getVar());

    // Nullable Param
    $isClass = $this->class instanceof ReflectionClassName;

    if ($this->optional)
    {
      if ($this->isStronglyTyped())
      {
        $Param->setType($isClass ? $this->class->getShortName() : $this->type);
      }

      if ($this->isNullableType())
      {
        $Param->setNullable(true);
      }
      elseif ($this->isImplicitNullable())
      {
        $Param->setDefaultValue(null);
      }
    }
    else
    {
      if ($isClass || PhpFeatures::isObjectType())
      {
        $Param->setType($isClass ? $this->class->getShortName() : $this->type);
      }
    }

    // Body
    $Setter->addBody(sprintf('$this->offsetSet(\'%s\', $%s);', $var, $var));

    // PhpDoc
    if ($this->schema->description)
    {
      $Setter->addComment($this->schema->description);
    }

    // Add the @param comment
    $null = $this->isNullable() ? '|null' : '';
    $Setter->addComment(sprintf('@param %s%s $%s', $null, $this->type, $var));

    // PhpDoc
    if ($this->schema->description)
    {
      $Setter->addComment($this->schema->description);
    }

    $null = $this->isNullable() ? '|null' : '';

    if ($this->class instanceof ReflectionClassName)
    {
      $Setter->addComment(sprintf('@param %s%s $%s', $this->class->getShortName(), $null, $var));
    }
    else
    {
      $Setter->addComment(sprintf('@param %s%s $%s', $this->type, $null, $var));
    }

    // Body
    $Setter->addBody(sprintf('$this->offsetSet(\'%s\', $%s);', $this->name, $var));
  }

  public function isNullableType(): bool
  {
    if ($this->optional)
    {
      if ($this->class instanceof ReflectionClassName)
      {
        return PhpFeatures::isNullableClassTypes();
      }
      elseif (PhpFeatures::isObjectType())
      {
        return PhpFeatures::isNullableBuiltins();
      }
    }

    return false;
  }

  public function isImplicitNullable(): bool
  {
    if ($this->optional)
    {
      if ($this->class instanceof ReflectionClassName)
      {
        return !PhpFeatures::isNullableClassTypes() && PhpFeatures::isImplicitNullable();
      }
      else
      {
        return !PhpFeatures::isNullableBuiltins() && PhpFeatures::isImplicitNullable();
      }
    }

    return false;
  }

  public function isStronglyTyped(): bool
  {
    if ($this->optional)
    {
      if ($this->class instanceof ReflectionClassName)
      {
        return PhpFeatures::isNullableClassTypes() || PhpFeatures::isImplicitNullable();
      }
      elseif (PhpFeatures::isObjectType())
      {
        return PhpFeatures::isNullableBuiltins() || PhpFeatures::isImplicitNullable();
      }

      return false;
    }
    else
    {
      return $this->class instanceof ReflectionClassName || PhpFeatures::isObjectType();
    }
  }

  public function hasDefault()
  {
    return $this->schema->hasDefault() || $this->isImplicitNullable();
  }

  public function getDefault()
  {
    if ($this->schema->hasDefault())
    {
      return $this->schema->default;
    }

    if ($this->isNullable())
    {
      if ($this->isImplicitNullable())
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

  public function getClass()
  {
    return $this->class;
  }
}
