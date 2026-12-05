<?php
header("Content-Type: text/plain; charset=utf-8");
define("LARAVEL_START", microtime(true));
require "/home/mastim/vendor/autoload.php";
$app = require "/home/mastim/bootstrap/app.php";
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

// Reset admin password
$admin = \App\Models\User::where("username", "admin")->first();
if ($admin) {
    $admin->password_hash = \Illuminate\Support\Facades\Hash::make("Hossein_13841223");
    $admin->role = "admin";
    $admin->save();
    echo "OK: admin password reset + role=admin\n";
    echo "role: " . $admin->role . "\n";
} else {
    echo "ERROR: admin user not found\n";
}

// Clean up temp files
$tempFiles = [
    "/home/mastim/public_html/diag_db.php",
    "/home/mastim/public_html/create_admin.php",
    "/home/mastim/public_html/fix_perms.php"
];
foreach ($tempFiles as $f) {
    if (file_exists($f)) {
        @unlink($f);
        echo "deleted: " . basename($f) . "\n";
    }
}

// Clear config cache
$cacheDir = "/home/mastim/bootstrap/cache";
foreach (glob($cacheDir . "/*.php") as $c) {
    if (basename($c) !== ".gitignore") @unlink($c);
}
echo "cache cleared\n";
echo "DONE";