<?php

namespace {
    if (! function_exists('env')) {
        function env($key, $default = null)
        {
            $value = getenv($key);

            return $value === false ? $default : $value;
        }
    }

    if (! function_exists('config_path')) {
        function config_path($path = '')
        {
            return '/config/' . $path;
        }
    }
}

namespace Illuminate\Support {
    if (! class_exists(ServiceProvider::class, false)) {
        class ServiceProvider
        {
            /** @var mixed */
            protected $app;

            public function __construct($app)
            {
                $this->app = $app;
            }

            protected function mergeConfigFrom($path, $key)
            {
                $config = $this->app['config'];
                $config->set($key, array_merge(require $path, (array) $config->get($key, [])));
            }

            protected function publishes(array $paths, $groups = null)
            {
            }
        }
    }
}

namespace Illuminate\Support\Facades {
    if (! class_exists(Facade::class, false)) {
        abstract class Facade
        {
        }
    }
}
