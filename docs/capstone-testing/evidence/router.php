<?php
$path=parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (is_file(getcwd().'/public'.$path)) return false;
require getcwd().'/vendor/autoload.php';
$app=require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment('testing') || config('database.default')!=='sqlite' || realpath(config('database.connections.sqlite.database'))!==realpath(getenv('CAPSTONE_RESTORED')) || !is_file(getenv('CAPSTONE_RESTORED'))) throw new RuntimeException('Browser isolation failed');
Illuminate\Support\Carbon::setTestNow(Illuminate\Support\Carbon::parse('next Monday 08:05','Asia/Manila'));
$app->handleRequest(Illuminate\Http\Request::capture());

