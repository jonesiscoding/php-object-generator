<?php

namespace DevCoding\PhpGenerator\ArrayObject;

use DevCoding\PhpGenerator\Base\NestedPropertyInterface;
use DevCoding\PhpGenerator\Base\NestedPropertyTrait;
use DevCoding\PhpGenerator\Base\ObjectPropertyInterface;
use DevCoding\PhpGenerator\Reflection\ReflectionClassName;
use Nette\PhpGenerator\ClassType;
use Swaggest\JsonSchema\Schema;
use Swaggest\JsonSchema\SchemaContract;

class ObjectMapProperty extends ObjectProperty implements ObjectPropertyInterface, NestedPropertyInterface
{
  use ArrayBaseTrait;
  use NestedPropertyTrait;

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
    if (!in_array(Schema::OBJECT, $type))
    {
      throw new \InvalidArgumentException('Property type must be an object');
    }

    if (!isset($property->additionalProperties) || !$property->additionalProperties instanceof Schema)
    {
      throw new \InvalidArgumentException('Property schema must specify an "additionalProperties" attribute with a schema.');
    }

    parent::validate($property->additionalProperties);

    return $property;
  }

  public static function getInnerSchema(Schema $schema): Schema
  {
    if ($additional = $schema->additionalProperties ?? null)
    {
      if ($additional instanceof Schema)
      {
        return $additional;
      }
    }

    throw new \InvalidArgumentException('The given schema must have an "additionalProperties" attribute that is a separate '.Schema::class);
  }

  public static function getClassFromSchema(Schema $schema)
  {
    return !empty($schema->{'x-php-class'}) ? new ReflectionClassName($schema->{'x-php-class'}) : null;
  }

  protected function __construct(Schema $property, string $name, bool $optional)
  {
    $this->outer = $property;

    /** @var Schema $addProps */
    $addProps = $property->additionalProperties;

    parent::__construct($addProps, $name, $optional);

    $this->type = 'array';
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
    $var         = $this->getVar();
    $setterName  = 'set'.$this->name->pascal();
    $Constructor = $this->getConstructor($ClassType);

    $Constructor->addBody(sprintf(
      '%s$%s = $array["%s"] ?? $this->_defaults["%s"] ?? null;',
      "\n",
      $var,
      $this->name,
      $this->name
    ));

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

  public function configureProperty(ClassType $ClassType)
  {
    $null = $this->isNullable() ? '|null' : '';
    if ($this->class instanceof ReflectionClassName)
    {
      $comment = sprintf('@property %s[]%s $%s (%s)', $this->class->getShortName(), $null, $this->getVar(), $this->name);
    }
    else
    {
      $comment = sprintf('@property array%s $%s (%s)', $null, $this->getVar(), $this->name);
    }

    $ClassType->addComment($comment);

    if ($this->getOuter()->hasDefault())
    {
      $this->addDefaultValue($ClassType, $this->name, $this->getOuter()->getDefault());
    }
  }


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
      $Setter->addComment('Map of objects with the description: '.$description);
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
}
