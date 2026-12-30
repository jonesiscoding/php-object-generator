<?php

namespace DevCoding\PhpGenerator\Base;

use DevCoding\PhpGenerator\Reflection\ReflectionClassName;
use Swaggest\JsonSchema\Schema;

interface ObjectPropertyInterface
{
  public function getSchema(): Schema;

  /**
   * @return ReflectionClassName|null
   */
  public function getClass();

  /**
   * @param Schema $schema
   *
   * @return ReflectionClassName|null
   */
  public static function getClassFromSchema(Schema $schema);
}
