<?php
declare(strict_types=1);

/**
 * Erstellt aus dem develop-Verzeichnis einen bereinigten produce-Stand.
 * Aufruf: php tools/build_produce.php [Zielverzeichnis]
 */
$source = realpath(dirname(__DIR__));
$target = $argv[1] ?? dirname($source) . DIRECTORY_SEPARATOR . 'produce_build';

if ($source === false) {
    fwrite(STDERR, "Quellverzeichnis wurde nicht gefunden.\n");
    exit(1);
}

$excludedNames = [
    '.git', '.github', '.gitignore', '.gitattributes',
    'test_attachments', 'tools',
];
$excludedFiles = [
    'TEST_TODO_PHASE_0.html', 'TEST_ANHAENGE_PHASE_0_2.html',
    'InformUser_Phase_0_Test_TODO.html', 'AENDERUNG_PHASE_0_2_1.txt',
    'PHASE_0_DATEILISTE.txt', 'ENVIRONMENT.txt',
];

$deleteTree = static function (string $path) use (&$deleteTree): void {
    if (!file_exists($path)) return;
    if (is_dir($path) && !is_link($path)) {
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') continue;
            $deleteTree($path . DIRECTORY_SEPARATOR . $entry);
        }
        rmdir($path);
        return;
    }
    unlink($path);
};

$deleteTree($target);
mkdir($target, 0775, true);

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);
foreach ($iterator as $item) {
    $relative = substr($item->getPathname(), strlen($source) + 1);
    $parts = preg_split('~[\\\\/]~', $relative) ?: [];
    if (array_intersect($parts, $excludedNames) !== []) continue;
    if (in_array($item->getFilename(), $excludedFiles, true)) continue;
    $destination = $target . DIRECTORY_SEPARATOR . $relative;
    if ($item->isDir()) {
        if (!is_dir($destination)) mkdir($destination, 0775, true);
    } else {
        $parent = dirname($destination);
        if (!is_dir($parent)) mkdir($parent, 0775, true);
        copy($item->getPathname(), $destination);
    }
}

echo "Produce-Stand erstellt: {$target}\n";
