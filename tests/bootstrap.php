<?php

require __DIR__ . '/../vendor/autoload.php';

// Minimal stand-ins for the framework classes the adapters extend, so the
// adapters can be tested without installing Laravel or Yii2.
require __DIR__ . '/stubs/yii.php';
require __DIR__ . '/stubs/laravel.php';
