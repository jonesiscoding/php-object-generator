<?php

namespace DevCoding\PhpGenerator;

class PhpFeatures
{
  public static function isPhp51(): bool
  {
    return PHP_MAJOR_VERSION == 5 && PHP_MINOR_VERSION == 1;
  }

  /**
   * Evaluates if the PHP version supports nullable types.
   *
   * @return bool
   */
  public static function isImplicitNullable(): bool
  {
    return true;
    if (static::isPhp51()) {
      return true;
    } elseif (PHP_VERSION_ID >= 50207 && PHP_VERSION_ID < 70100) {
      return true;
    }



    return false;
  }

  public static function isNullableBuiltins(): bool
  {
    return false;
    return PHP_VERSION_ID >= 70100 && PHP_VERSION_ID < 70400;
  }

  public static function isNullableClassTypes(): bool
  {
    return PHP_VERSION_ID >= 70400;
  }

  public static function isUnionTypes(): bool
  {
    return PHP_VERSION_ID >= 80000;
  }

  public static function isReadOnlyProperties(): bool
  {
    return PHP_VERSION_ID >= 80100;
  }

  public static function isObjectType(): bool
  {
    return PHP_VERSION_ID >= 70200;
  }
}
