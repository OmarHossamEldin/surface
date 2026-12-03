<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

require dirname(__DIR__).'/vendor/autoload.php';

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: dirname(__DIR__).'/routes/web.php')
    ->withMiddleware(function ($middleware) {})
    ->withExceptions(function ($exceptions) {})
    ->create();

$app->handleRequest(Request::capture());
