<?php

use App\Http\Controllers\NotificationPreferenceController;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || config('database.default') !== 'mysql'
    || config('database.connections.mysql.database') !== 'iqams_enrollment_test'
    || config('database.connections.mysql.host') !== '127.0.0.1'
    || (string) config('database.connections.mysql.port') !== '13317'
    || config('database.connections.mysql.url')) {
    throw new RuntimeException('Preference race requires the disposable enrollment test database.');
}
$input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$user = User::findOrFail($input['userId']);
$request = Request::create('/settings/notification-preferences', 'PATCH', [
    'preferences' => ['enrollment_approval_update' => $input['enabled']],
]);
$request->setUserResolver(fn () => $user);
while (microtime(true) < $input['start']) {
    usleep(1000);
}
echo app(NotificationPreferenceController::class)->update($request)->getStatusCode();
