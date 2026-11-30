<?php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c = $app['db']->connection();
if (!$app->environment('testing') || $c->getDriverName() !== 'sqlite' || $c->getDatabaseName() !== ':memory:' || $c->select('pragma database_list')[0]->file !== '' || config('mail.default') !== 'array') {
    throw new RuntimeException('Isolation preflight failed');
}
echo "Testing environment; SQLite main database has no file; mail transport array.\n";
