<?php
// _mas_dbcleanup.php - temporary: remove v2 schema (equivalent of migration down()).
header('Content-Type: application/json; charset=utf-8');
$TOKEN = 'MASDEP-7f3a9c21e64b';
if (!hash_equals($TOKEN, (string)($_SERVER['HTTP_X_DEPLOY_TOKEN'] ?? ''))) {
    http_response_code(403); die('{"ok":false,"error":"forbidden"}');
}
$root = __DIR__;
if (basename($root) === 'public_html') { $root = dirname($root); }
require $root . '/vendor/autoload.php';
$app = require_once $root . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$log = [];
foreach (['system_settings','screen_share_signals','screen_share_sessions','voter_codes','support_messages','support_conversations'] as $t) {
    $exists = Schema::hasTable($t);
    if ($exists) { Schema::drop($t); }
    $log[] = $t . ': ' . ($exists ? 'dropped' : 'absent');
}
if (Schema::hasTable('speakers')) {
    $cols = Schema::getColumnListing('speakers');
    foreach (['group_name','room_role'] as $c) {
        if (in_array($c, $cols, true)) { Schema::table('speakers', function ($t) use ($c) { $t->dropColumn($c); }); }
        $log[] = 'speakers.' . $c . ': ' . (in_array($c, $cols, true) ? 'dropped' : 'absent');
    }
}
if (Schema::hasTable('rooms')) {
    $cols = Schema::getColumnListing('rooms');
    foreach (['template','template_settings','screen_share_enabled','screen_share_audience'] as $c) {
        if (in_array($c, $cols, true)) { Schema::table('rooms', function ($t) use ($c) { $t->dropColumn($c); }); }
        $log[] = 'rooms.' . $c . ': ' . (in_array($c, $cols, true) ? 'dropped' : 'absent');
    }
}
if (Schema::hasTable('users')) {
    $cols = Schema::getColumnListing('users');
    foreach (['system_role','locale','layout_mode'] as $c) {
        if (in_array($c, $cols, true)) { Schema::table('users', function ($t) use ($c) { $t->dropColumn($c); }); }
        $log[] = 'users.' . $c . ': ' . (in_array($c, $cols, true) ? 'dropped' : 'absent');
    }
}
// remove migration record if present
if (Schema::hasTable('migrations')) {
    DB::table('migrations')->where('migration', 'like', '%add_mas_v2_features%')->delete();
    $log[] = 'migration row: removed';
}
echo json_encode(['ok' => true, 'log' => $log]);
