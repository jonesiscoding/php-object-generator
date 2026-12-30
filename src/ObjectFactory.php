<?php

namespace DevCoding\PhpGenerator;

use DevCoding\PhpGenerator\ArrayObject\ObjectCollectionProperty;
use DevCoding\PhpGenerator\ArrayObject\ObjectMapProperty;
use DevCoding\PhpGenerator\ArrayObject\ObjectProperty;
use DevCoding\PhpGenerator\Base\ObjectPropertyInterface;
use DevCoding\PhpGenerator\Reflection\ReflectionClassName;
use Nette\PhpGenerator\ClassType;
use Nette\PhpGenerator\PhpFile;
use Nette\PhpGenerator\PhpNamespace;
use Nette\PhpGenerator\Printer;
use Nette\PhpGenerator\PsrPrinter;
use Swaggest\JsonSchema\Schema;
use Swaggest\JsonSchema\SchemaContract;

class ObjectFactory
{
  /** @var PhpNamespace[] */
  protected $namespaces = array();
  /** @var ClassType[] */
  protected $classes = array();
  /** @var SchemaContract[] */
  protected $schema = array();
  /** @var PhpFile[] */
  protected $files = array();
  /** @var string */
  protected $projectDir;
  /** @var Printer */
  protected $printer;

  public function __construct(string $projectDir, Printer $printer = null)
  {
    $this->projectDir = $projectDir;
    $this->printer    = $printer ?? new PsrPrinter();
  }

  public function fromFile(string $file)
  {
    $this->fromJson(file_get_contents($file));
  }

  public function fromJson(string $json)
  {
    $obj    = json_decode($json);
    $schema = Schema::import($obj);
    $this->fromSchema($schema);
  }

  /**
   * @param SchemaContract $schema
   *
   * @return void
   */
  public function fromSchema(SchemaContract $schema)
  {
    if ($obj = $this->getObjectFromSchema($schema))
    {
      $obj->getProperties();
      // Generate all classes recursively
      $this->generateClassesRecursively($obj);
    }
  }

  /**
   * @param ObjectPropertyInterface $obj
   *
   * @return void
   */
  protected function generateClassesRecursively(ObjectPropertyInterface $obj)
  {
    $this->schema[] = $obj->getSchema();

    if ($class = $obj->getClass())
    {
      if (!$this->hasClass($class))
      {
        $this->generateBaseClass($obj);
        $this->generateRegularClass($obj);

        foreach($obj->getProperties() as $name => $property)
        {
          if ($property instanceof ObjectPropertyInterface)
          {
            $this->generateClassesRecursively($property);
          }
        }
      }
    }
    else
    {
      foreach($obj->getProperties() as $name => $property)
      {
        if ($property instanceof ObjectPropertyInterface)
        {
          $this->generateClassesRecursively($property);
        }
      }
    }
  }

  protected function hasClass(ReflectionClassName $className): bool
  {
    if ($file = $this->files[$className->getName()] ?? null)
    {
      foreach($file->getNamespaces() as $phpNamespace)
      {
        $classes = $phpNamespace->getClasses();
        foreach($classes as $classType)
        {
          $fqcn = $phpNamespace->getName() . "\\" . $classType->getName();
          if ($fqcn === $className->getName())
          {
            return true;
          }
        }
      }
    }

    return false;
  }

  /**
   * @param SchemaContract $schema
   * @param string         $name
   * @param bool           $optional
   *
   * @return ObjectPropertyInterface|null
   */
  protected function getObjectFromSchema(SchemaContract $schema, string $name = "", bool $optional = false)
  {
    if ($schema instanceof Schema)
    {
      $possible = array(ObjectCollectionProperty::class, ObjectMapProperty::class, ObjectProperty::class);
      foreach($possible as $try)
      {
        /** @var ObjectPropertyInterface $try */
        if ($try::is($schema))
        {
          return $try::from($schema, $name, $optional);
        }
      }
    }

    return null;
  }

  /**
   * @param ReflectionClassName $fqcn
   *
   * @return PhpFile
   */
  protected function addFile(ReflectionClassName $fqcn): PhpFile
  {
    $name = $fqcn->getName();
    if (!isset($this->files[$name]))
    {
      $this->files[$name] = new PhpFile();
    }

    return $this->files[$name];
  }

  /**
   * @param ReflectionClassName $className
   *
   * @return PhpNamespace
   */
  protected function addNamespace(ReflectionClassName $className): PhpNamespace
  {
    $nsStr = $className->getNamespace();
    $file  = $this->addFile($className);

    foreach($file->getNamespaces() as $namespace)
    {
      if ($namespace->getName() === $nsStr)
      {
        return $namespace;
      }
    }

    return $file->addNamespace($nsStr);
  }

  /**
   * @param ReflectionClassName $ClassName
   *
   * @return ClassType
   */
  protected function addClass(ReflectionClassName $ClassName): ClassType
  {
    $nsObj = $this->addNamespace($ClassName);
    $clStr = $ClassName->getName();

    foreach($nsObj->getClasses() as $classType)
    {
      $fqcn = $nsObj->getName() . "\\" . $classType->getName();
      if ($fqcn === $clStr)
      {
        return $classType;
      }
    }

    return $nsObj->addClass($ClassName->getShortName());
  }

  /**
   * @param ObjectPropertyInterface $obj
   *
   * @return void
   */
  private function generateRegularClass(ObjectPropertyInterface $obj)
  {
    $fqcn    = $obj->getClass();
    $closure = function(PhpFile $file, ClassType $class) use ($obj, $fqcn) {
      $class->addExtend($this->getBaseClass($fqcn)->getName());
    };

    $this->generateClass($obj->getSchema(), $fqcn, $closure);
  }

  /**
   * @param ObjectPropertyInterface $obj
   *
   * @return void
   */
  private function generateBaseClass(ObjectPropertyInterface $obj)
  {
    // Determine base namespace (insert "Base" between namespace and short class name)
    $baseClassName = $this->getBaseClass($obj->getClass());

    $closure = function(PhpFile $file, ClassType $class, PhpNamespace $namespace) use ($obj, $baseClassName) {
      $class->addExtend("\\ArrayObject");
      $obj->configureClass($class);
      foreach($obj->getProperties() as $prop)
      {
        $prop->configureProperty($class);
        $prop->configureSetter($class);
        $prop->configureConstructor($class);

        if ($prop instanceof ObjectPropertyInterface)
        {
          if ($propClass = $prop->getClass())
          {
            $namespace->addUse((string) $propClass);
          }
        }
      }
    };

    $this->generateClass($obj->getSchema(), $baseClassName, $closure);
  }

  /**
   * @param ReflectionClassName $fqcn
   *
   * @return ReflectionClassName
   */
  protected function getBaseClass(ReflectionClassName $fqcn)
  {
    // Determine base namespace (insert "Base" between namespace and short class name)
    $baseNamespace = $fqcn->getNamespace() . '\\Base';
    $baseClassStr  = sprintf('Base%s', $fqcn->getShortName());

    return new ReflectionClassName($baseNamespace . '\\' . $baseClassStr);
  }

  /**
   * Generate class file
   *
   * @param SchemaContract      $schema
   * @param ReflectionClassName $fqcn Full Qualified Class Name
   * @param \Closure|null       $closure
   *
   * @return void
   */
  private function generateClass(SchemaContract $schema, ReflectionClassName $fqcn, \Closure $closure = null)
  {
    if(!$schema instanceof Schema)
    {
      return;
    }

    // Determine regular namespace (same as original FQCN)
    $file      = $this->addFile($fqcn);
    $namespace = $this->addNamespace($fqcn);
    $class     = $this->addClass($fqcn);

    // Get the path for Regular classes using PSR-4 rules
    $filePath  = $fqcn->getPath($this->projectDir);
    $outputDir = dirname($filePath);

    // Create output directory if it doesn't exist
    if (!file_exists($outputDir))
    {
      mkdir($outputDir, 0755, true);
    }

    if($closure instanceof \Closure)
    {
      $closure($file, $class, $namespace);
    }
  }

  /**
   * @return ReflectionClassName[]
   */
  public function getClasses()
  {
    return array_map(function($v) { return new ReflectionClassName($v); }, array_keys($this->files));
  }

  public function isFresh(ReflectionClassName $className, bool $force = false)
  {
    $path = $className->getPath($this->projectDir);

    // Do not regenerate standard classes unless forced.
    if (!str_ends_with($className->getNamespace(), 'Base') && is_file($path) && !$force)
    {
      return true;
    }

    return false;
  }

  /**
   * @param ReflectionClassName|null $class
   *
   * @return bool|void
   * @throws \Throwable
   */
  public function write(ReflectionClassName $class = null, bool $force = false)
  {
    if ($class)
    {
      return $this->writeFile($this->files[$class->getName()], $class, $force);
    }

    foreach($this->files as $class => $file)
    {
      $this->writeFile($file, new ReflectionClassName($class), $force);
    }
  }

  /**
   * @param PhpFile             $file
   * @param ReflectionClassName $className
   * @param bool                $force
   *
   * @return bool
   * @throws \Throwable
   */
  protected function writeFile(PhpFile $file, ReflectionClassName $className, $force = false)
  {
    if ($this->isFresh($className, $force))
    {
      return true;
    }

    $path = $className->getPath($this->projectDir);

    try
    {
      if (method_exists($this->printer, 'write'))
      {
        return $this->printer->write($file, $path);
      }
      else
      {
        return (bool) file_put_contents($path, $this->printer->printFile($file));
      }
    }
    catch(\Throwable $e)
    {
      throw $e;
    }
  }

  ////  private function generateUse(ClassType $class, NestedPropertyInterface $obj)
  ////  {
  ////    $namespace = $class->getNamespace();
  ////    $schema    = $schema->getSchema();
  ////
  ////    foreach ($schema->properties as $propertyName => $property)
  ////    {
  ////      $propObj = $this->getProperty($property);
  ////      if ($propObj instanceof NestedPropertyInterface)
  ////      {
  ////        if ($propClass = $propObj->getClass())
  ////        {
  ////          $namespace->addUse($propClass->getName());
  ////        }
  ////      }
  ////    }
  ////  }
  ////
  ////  private function generatePropertyComments(ClassType $class, NestedPropertyInterface $obj)
  ////  {
  ////    // TODO: You are here
  ////    $schema = $obj->getSchema();
  ////    foreach ($schema->properties as $propertyName => $property)
  ////    {
  ////      $type    = $this->getPropertyType($property);
  ////      $comment = sprintf('@property %s $%s', $type ?? 'mixed', $propertyName);
  ////      $class->addComment($comment);
  ////    }
  ////  }
  ////
  ////  /**
  ////   * Generate constructor for Base class with recursive handling
  ////   *
  ////   * @param ClassType $class
  ////   * @param Schema $schema
  ////   * @return void
  ////   */
  ////  private function generateBaseConstructor(ClassType $class, NestedPropertyInterface $obj)
  ////  {
  ////    $constructor = new Constructor($class);
  ////    $obj->construct($obj);
  ////  }
  ////
  ////  /**
  ////   * Generate setters for Base class with recursive handling
  ////   *
  ////   * @param ClassType $class
  ////   * @param SchemaContract $schema
  ////   * @return void
  ////   */
  ////  private function generateSetters(ClassType $class, NestedPropertyInterface $obj)
  ////  {
  ////    $schema = $obj->getSchema();
  ////    foreach ($schema->properties as $propertyName => $property)
  ////    {
  ////      $setter = new Setter($class, $property, $propertyName);
  ////      $obj->setter($setter);
  ////    }
  ////  }
  //
  //  /**
  //   * Get property type for PHPDoc
  //   *
  //   * @param object $property
  //   * @return string|null
  //   */
  //  private function getPropertyType($property)
  //  {
  //    if (!isset($property->type))
  //    {
  //      return null;
  //    }
  //
  //    switch ($property->type)
  //    {
  //      case 'string':
  //        return 'string';
  //      case 'integer':
  //        return 'int';
  //      case 'number':
  //        return 'float';
  //      case 'boolean':
  //        return 'bool';
  //      case 'array':
  //        return 'array';
  //      case 'object':
  //        if (isset($property->x['php-class']))
  //        {
  //          return $property->x['php-class'];
  //        }
  //
  //        return null;
  //      default:
  //        return null;
  //    }
  //  }

  //  /**
  //   * Determine if the given value is a Schema instance that represents an object with its own properties.
  //   *
  //   * @param Schema|mixed $subSchema
  //   * @return bool
  //   */
  //  public function isObjectWithSchema($subSchema): bool
  //  {
  //    if ($subSchema instanceof Schema)
  //    {
  //      if (Schema::OBJECT === $subSchema->type && !empty($subSchema->properties))
  //      {
  //        return true;
  //      }
  //    }
  //
  //    return false;
  //  }
  //
  //  public function isObjectArrayWithSchema($subSchema): bool
  //  {
  //    return $subSchema instanceof Schema && JsonSchema::OBJECT === $subSchema->type && empty($subSchema->properties) && !empty($subSchema->additionalProperties) && $subSchema->additionalProperties instanceof Schema && isset($subSchema->additionalProperties->{'x-php-class'});
  //  }

  //  /**
  //   * Determine if the given value is a Schema instance that represents an array of items with a single schema.
  //   *
  //   * @param Schema|mixed $subSchema
  //   *
  //   * @return bool
  //   */
  //  public function isArrayWithSingleSchema($subSchema): bool
  //  {
  //    if ($subSchema instanceof Schema)
  //    {
  //      if (Schema::_ARRAY === $subSchema->type && $subSchema->items instanceof Schema)
  //      {
  //        if (Schema::OBJECT === $subSchema->items->type && !empty($subSchema->items->properties))
  //        {
  //          return true;
  //        }
  //      }
  //    }
  //
  //    return false;
  //  }
}
