<?php

declare(strict_types=1);

/**
 * CLI test runner: runs every tests/*_test.php in its own PHP process,
 * counts the lines starting with OK and FAIL in each suite, then prints
 * a summary table and the total.
 *
 * Run with:  C:\xampp\php\php.exe tests\run_all.php   (or /mnt/c/xampp/php/php.exe)
 *
 * The database is NOT reset here: import sql/schema.sql then sql/seed.sql first.
 * pdf_test.php is skipped: it writes PDF files and needs `composer install`,
 * so it is checked by hand (it does not touch the database).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script runs on the command line only.\n");
}

$skipped = ['pdf_test.php'];

$suites = [];
foreach (glob(__DIR__ . '/*_test.php') ?: [] as $file) {
    if (!in_array(basename($file), $skipped, true)) {
        $suites[] = $file;
    }
}
sort($suites);

if ($suites === []) {
    fwrite(STDERR, "No test script found in tests/.\n");
    exit(1);
}

echo 'Test suites - import sql/schema.sql then sql/seed.sql BEFORE running them.' . PHP_EOL;
echo 'This script does not reset the database.' . PHP_EOL . PHP_EOL;

$rows      = [];
$totalOk   = 0;
$totalFail = 0;
$broken    = [];

foreach ($suites as $file) {
    $name   = basename($file);
    $output = [];
    $code   = 0;

    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $output, $code);

    $ok   = 0;
    $fail = 0;
    foreach ($output as $line) {
        if (str_starts_with($line, 'OK')) {
            $ok++;
        } elseif (str_starts_with($line, 'FAIL')) {
            $fail++;
        }
    }

    $rows[]     = [$name, $ok, $fail];
    $totalOk   += $ok;
    $totalFail += $fail;

    if ($code !== 0) {
        $broken[$name] = [$code, $output === [] ? '' : (string)end($output)];
    }
}

echo sprintf('%-30s %5s %5s', 'Suite', 'OK', 'FAIL') . PHP_EOL;
echo str_repeat('-', 42) . PHP_EOL;
foreach ($rows as [$name, $ok, $fail]) {
    echo sprintf('%-30s %5d %5d', $name, $ok, $fail) . PHP_EOL;
}
echo str_repeat('-', 42) . PHP_EOL;
echo sprintf('%-30s %5d %5d', 'TOTAL', $totalOk, $totalFail) . PHP_EOL;

if ($broken !== []) {
    echo PHP_EOL . 'WARNING: these suites exited with an error:' . PHP_EOL;
    foreach ($broken as $name => [$code, $lastLine]) {
        echo sprintf('  - %s (exit code %d): %s', $name, $code, $lastLine) . PHP_EOL;
    }
}

exit(($totalFail > 0 || $broken !== []) ? 1 : 0);
