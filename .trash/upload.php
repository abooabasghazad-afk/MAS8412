<?php
// Upload & extract ZIP for frontend update
$zipFile = __DIR__ . "/frontend-new.zip";
$targetDir = __DIR__;

if (!file_exists($zipFile)) {
    die("ZIP file not found: frontend-new.zip");
}

$zip = new ZipArchive();
$res = $zip->open($zipFile);
if ($res !== true) {
    die("Error opening ZIP: " . $res);
}

$zip->extractTo($targetDir);
$zip->close();

echo "ZIP extracted successfully to: " . $targetDir;
echo "<br><a href=\"index.html\">Back to File Manager</a>";
?>
