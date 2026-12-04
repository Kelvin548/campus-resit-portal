<?php
// make_zip.php - Create clean Linux-compatible deploy.zip (full) and update.zip (fast patch without vendor)
$projectDir = realpath('C:/xampp/htdocs/campus-resit-portal');

function buildPortalZip(string $projectDir, string $outputName, bool $includeVendor): void
{
    $zipFile = $projectDir . '/' . $outputName;
    if (file_exists($zipFile)) {
        unlink($zipFile);
    }

    $zip = new ZipArchive();
    if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        die("Failed to create {$outputName}\n");
    }

    $folders = ['app', 'bootstrap', 'config', 'database', 'public', 'resources', 'routes', 'storage'];
    if ($includeVendor) {
        $folders[] = 'vendor';
    }
    $files = ['.htaccess', 'artisan', 'composer.json'];

    // Add .env.production as .env
    $zip->addFile($projectDir . '/.env.production', '.env');

    foreach ($files as $f) {
        $path = $projectDir . '/' . $f;
        if (file_exists($path)) {
            $zip->addFile($path, $f);
        }
    }

    foreach ($folders as $folder) {
        $dir = $projectDir . '/' . $folder;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            $fullPath = $item->getPathname();
            $relativePath = substr($fullPath, strlen($projectDir) + 1);
            $normalizedRelativePath = str_replace('\\', '/', $relativePath);

            if ($item->isDir()) {
                $zip->addEmptyDir($normalizedRelativePath);
            } else {
                $base = basename($normalizedRelativePath);
                if ($base !== '.gitignore' && (
                    str_starts_with($normalizedRelativePath, 'storage/framework/sessions/') ||
                    str_starts_with($normalizedRelativePath, 'storage/framework/views/') ||
                    str_starts_with($normalizedRelativePath, 'storage/framework/cache/data/') ||
                    str_starts_with($normalizedRelativePath, 'storage/logs/')
                )) {
                    continue;
                }
                $zip->addFile($fullPath, $normalizedRelativePath);
            }
        }
    }

    $zip->close();
    echo "Successfully created Linux-compatible {$outputName}: " . filesize($zipFile) . " bytes\n";
}

buildPortalZip($projectDir, 'deploy.zip', true);
buildPortalZip($projectDir, 'update.zip', false);
