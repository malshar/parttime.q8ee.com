<?php

use Illuminate\Session\ArraySessionHandler;

require __DIR__.'/../vendor/autoload.php';

// PHP 8.6 reports a compile-time deprecation when this framework class is first loaded.
// Loaded inside a request, Laravel's error handler turns it into an exception and fails
// whichever test makes the first HTTP call. Loading it here keeps it a plain notice.
class_exists(ArraySessionHandler::class);
