<?php

namespace DevCoding\PhpGenerator\Base;

use Swaggest\JsonSchema\Schema;

trait NestedPropertyTrait
{
  /** @var Schema */
  protected $outer;

  /**
   * @return Schema
   */
  public function getOuter(): Schema
  {
    return $this->outer;
  }

  /**
   * @return mixed|null
   */
  public function getDefault()
  {
    $OuterSchema = $this->getOuter();
    if ($OuterSchema->hasDefault())
    {
      return $OuterSchema->default;
    }

    if ($this->getSchema()->hasDefault())
    {
      return array($this->getSchema()->default);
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

  public function hasDefault()
  {
    return $this->getOuter()->hasDefault() || $this->getSchema()->hasDefault() || $this->isImplicitNullable();
  }
}

