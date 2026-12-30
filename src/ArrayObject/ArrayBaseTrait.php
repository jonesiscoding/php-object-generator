<?php

namespace DevCoding\PhpGenerator\ArrayObject;

use Nette\PhpGenerator\ClassType;
use Nette\PhpGenerator\Property;

trait ArrayBaseTrait
{
  /**
   * @param ClassType $ClassType
   *
   * @return Property
   */
  protected function getDefaultsProperty(ClassType $ClassType): Property
  {
    if (!$ClassType->hasProperty('_defaults'))
    {
      $defaults = $ClassType->addProperty('_defaults', array())->setProtected();
    }
    else
    {
      $defaults = $ClassType->getProperty('_defaults');
    }

    return $defaults;
  }

  /**
   * @param ClassType $ClassType
   * @param string    $key
   * @param mixed     $value
   *
   * @return $this
   */
  protected function addDefaultValue(ClassType $ClassType, string $key, $value)
  {
    $prop = $this->getDefaultsProperty($ClassType);
    $vals = $prop->getValue();

    if ($value instanceof \stdClass || is_array($value))
    {
      $value = json_decode(json_encode($value), true);
    }

    // Add the value to the array
    $vals[$key] = $value;

    // Update the property with the new value
    $prop->setValue($vals);

    return $this;
  }
}
