<?php

namespace DevCoding\PhpGenerator\Base;

use DevCoding\PhpGenerator\Reflection\ReflectionClassName;
use Swaggest\JsonSchema\Schema;

interface NestedPropertyInterface
{
  public static function getInnerSchema(Schema $schema): Schema;

  public function getOuter(): Schema;

  /**
   * @return ReflectionClassName|null;
   */
  public function getClass();
}
