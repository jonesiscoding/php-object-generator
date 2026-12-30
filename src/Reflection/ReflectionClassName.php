<?php

namespace DevCoding\PhpGenerator\Reflection;

use DevCoding\Reflection\ReflectionClassName as BaseReflectionClassName;

class ReflectionClassName extends BaseReflectionClassName
{
  protected $dir;

  /**
   * @return string|null
   */
  public function getPath($projectDir = null)
  {
    // Read namespace path from composer.json
    $projectDir = $projectDir ?? $this->getProjectDir();
    $composerFile = $projectDir . '/composer.json';

    if(!file_exists($composerFile)) {
        return null;
    }

    $composerJson = json_decode(file_get_contents($composerFile), true);
    
    // Check if autoload section exists
    if (!isset($composerJson['autoload'])) {
        return null;
    }
    
    $autoload = $composerJson['autoload'];
    $namespace = $this->getNamespace();
    
    // Look for psr-4 mappings
    if (isset($autoload['psr-4'])) {
        $psr4 = $autoload['psr-4'];
        
        // Find the longest matching prefix
        $longestPrefix = '';
        $matchingPaths = [];
        
        foreach ($psr4 as $prefix => $paths) {
            // Handle multiple paths for a single prefix
            if (!is_array($paths)) {
                $paths = [$paths];
            }
            
            // Check if the given namespace starts with the prefix
            if (strpos($namespace, $prefix) === 0) {
                // If this prefix is longer than the current longest match
                if (strlen($prefix) > strlen($longestPrefix)) {
                    $longestPrefix = $prefix;
                    $matchingPaths = $paths;
                }
            }
        }
        
        // If we found a matching prefix
        if ($longestPrefix !== '') {

            // Get the path and replace the namespace part with directory separators
            $relativePath = str_replace('\\', '/', substr($this->getName(), strlen($longestPrefix)));
            
            // Take first valid path from the array
            $path = $matchingPaths[0];
            
            // Remove trailing slash if present
            $path = rtrim($path, '/');
            
            // Construct full file path
            return sprintf ('%s/%s/%s.php', $projectDir, $path, $relativePath);
        }
    }

    // Fallback: Find the most common root path
    $commonPaths = [];
    
    if (isset($autoload['psr-4'])) {
        foreach ($autoload['psr-4'] as $prefix => $paths) {
            if (!is_array($paths)) {
                $paths = [$paths];
            }
            
            foreach ($paths as $path) {
                // Remove trailing slash
                $path = rtrim($path, '/');
                
                // Count how many times this path appears
                if (isset($commonPaths[$path])) {
                    $commonPaths[$path]++;
                } else {
                    $commonPaths[$path] = 1;
                }
            }
        }
    }
    
    // Find the most common path
    $commonPath = 'src';
    $maxCount = 0;
    
    foreach ($commonPaths as $path => $count) {
        if ($count > $maxCount) {
            $maxCount = $count;
            $commonPath = $path;
        }
    }
    
    // If we found a common path, use it as fallback
    if (!empty($commonPath)) {
      return sprintf('%s/%s/%s.php', $projectDir, $commonPath, str_replace('\\', '/', $this->getName()));
    }
  
    return null;
  }

  protected function getProjectDir()
  {
    if (null === $this->dir)
    {
      $r = new \ReflectionObject($this);

      if (!file_exists($dir = $r->getFileName()))
      {
        throw new \LogicException('Cannot auto-detect project directory.');
      }

      $dir = $rootDir = \dirname($dir);
      while (false !== strpos($dir, 'vendor') || !file_exists($dir.'/composer.json'))
      {
        if ($dir === \dirname($dir))
        {
          return $this->dir = $rootDir;
        }
        $dir = \dirname($dir);
      }

      $this->dir = $dir;
    }

    return $this->dir;
  }
}