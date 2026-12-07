<?php

namespace App\Support;

use Illuminate\Foundation\Application;

/**
 * Ang custom Application subclass — dito naka-map ang Backend/ at Frontend/ paths.
 *
 * Para saan: standard Laravel layout pa rin ang dating, kahit split ang folders.
 */
class ProjectApplication extends Application
{
    public function path(mixed $path = ''): string
    {
        return $this->joinPaths($this->appPath ?: $this->basePath('Backend'), $path);
    }

    public function resourcePath(mixed $path = ''): string
    {
        return $this->joinPaths($this->basePath('Frontend'), $path);
    }
}
