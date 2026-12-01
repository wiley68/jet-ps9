<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

$temporaryFile = null;
$autoloadStage = null;
$exitCode = 0;

try {
    if (!class_exists(ZipArchive::class)) {
        throw new RuntimeException('The PHP zip extension is required.');
    }

    $moduleDir = dirname(__DIR__);
    $source = file_get_contents($moduleDir . '/creditjet.php');
    if ($source === false || !preg_match('/\$this->version\s*=\s*[\'"]([0-9][0-9A-Za-z.+-]*)[\'"]\s*;/', $source, $matches)) {
        throw new RuntimeException('Cannot read the module version from creditjet.php.');
    }

    $distDir = $moduleDir . '/dist';
    if (!is_dir($distDir) && !mkdir($distDir, 0775, true)) {
        throw new RuntimeException('Cannot create dist directory.');
    }

    $composer = json_decode(file_get_contents($moduleDir . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
    $lock = json_decode(file_get_contents($moduleDir . '/composer.lock'), true, 512, JSON_THROW_ON_ERROR);
    if (($composer['config']['prepend-autoloader'] ?? null) !== false) {
        throw new RuntimeException('Composer prepend-autoloader must be disabled.');
    }
    if (($lock['packages'] ?? null) !== [] || array_diff_key($composer['require'] ?? [], ['php' => true])) {
        throw new RuntimeException('The ZIP builder generates an autoloader for a module with no runtime packages.');
    }

    $stage = $distDir . '/.autoload-' . bin2hex(random_bytes(8));
    if (!mkdir($stage, 0700)) {
        throw new RuntimeException('Cannot create Composer staging directory.');
    }
    $autoloadStage = $stage;
    if (!copy($moduleDir . '/composer.json', $stage . '/composer.json')
        || !copy($moduleDir . '/composer.lock', $stage . '/composer.lock')) {
        throw new RuntimeException('Cannot stage Composer metadata.');
    }

    $environment = array_filter(getenv(), static fn (string $key): bool => $key !== 'COMPOSER' && !str_starts_with($key, 'COMPOSER_'), ARRAY_FILTER_USE_KEY);
    $environment['COMPOSER_HOME'] = $stage . '/composer-home';
    $environment['COMPOSER_DISABLE_NETWORK'] = '1';
    $environment['COMPOSER_ROOT_VERSION'] = $matches[1];
    $composerProcess = proc_open(
        ['composer', '--no-plugins', '--no-scripts', '--no-interaction', 'dump-autoload', '--no-dev'],
        [0 => ['pipe', 'r'], 1 => STDOUT, 2 => STDERR],
        $pipes,
        $stage,
        $environment
    );
    if (!is_resource($composerProcess)) {
        throw new RuntimeException('Cannot start Composer to generate the runtime autoloader.');
    }
    fclose($pipes[0]);
    if (proc_close($composerProcess) !== 0 || !is_file($stage . '/vendor/autoload.php')) {
        throw new RuntimeException('Cannot generate the production Composer autoloader.');
    }

    $archivePath = $distDir . '/CC_PrestaShop_9_JET_v.' . $matches[1] . '.zip';
    $temporaryFile = tempnam($distDir, '.build-');
    if ($temporaryFile === false) {
        throw new RuntimeException('Cannot create temporary archive.');
    }

    $zip = new ZipArchive();
    if ($zip->open($temporaryFile, ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Cannot open temporary archive.');
    }

    // Explicit package contents keep local settings and development tools out of the ZIP.
    $paths = [
        'creditjet.php', 'index.php', 'logo.png', 'config.xml', 'config_bg.xml',
        'composer.json', 'composer.lock', 'CHANGELOG.md', 'sbom.json',
        'config', 'controllers', 'css', 'documents', 'js', 'mails', 'sql',
        'src', 'translations', 'views', 'vendor',
    ];

    foreach ($paths as $path) {
        $sourceRoot = $path === 'vendor' ? $stage : $moduleDir;
        $fullPath = $sourceRoot . '/' . $path;
        $files = is_dir($fullPath)
            ? new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
                new RecursiveDirectoryIterator($fullPath, FilesystemIterator::SKIP_DOTS),
                static fn (SplFileInfo $file): bool => !str_starts_with($file->getFilename(), '.') && !$file->isLink()
            ))
            : [new SplFileInfo($fullPath)];

        foreach ($files as $file) {
            if (!$file->isFile() || $file->isLink()) {
                throw new RuntimeException('Missing or unsupported package file: ' . $file->getPathname());
            }
            $relativePath = substr($file->getPathname(), strlen($sourceRoot) + 1);
            if (!$zip->addFile($file->getPathname(), 'creditjet/' . $relativePath)) {
                throw new RuntimeException('Cannot add file: ' . $relativePath);
            }
        }
    }

    if (!$zip->close() || !rename($temporaryFile, $archivePath)) {
        throw new RuntimeException('Cannot save the installation archive.');
    }
    $temporaryFile = null;

    foreach (glob($distDir . '/CC_PrestaShop_9_JET_v.*.zip') ?: [] as $oldArchive) {
        if ($oldArchive !== $archivePath && !unlink($oldArchive)) {
            throw new RuntimeException('Cannot remove old archive: ' . basename($oldArchive));
        }
    }

    fwrite(STDOUT, 'Created: ' . $archivePath . PHP_EOL);
} catch (Throwable $error) {
    fwrite(STDERR, 'Build failed: ' . $error->getMessage() . PHP_EOL);
    $exitCode = 1;
} finally {
    unset($zip);
    if (is_string($temporaryFile) && is_file($temporaryFile)) {
        unlink($temporaryFile);
    }
    if ($autoloadStage !== null) {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($autoloadStage, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            if ($file->isDir() && !$file->isLink()) {
                rmdir($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }
        rmdir($autoloadStage);
    }
}

exit($exitCode);
