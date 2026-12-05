<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

try {
    $app = new App\App(dirname(__DIR__));

    $app->db->exec(
        file_get_contents(
            dirname(__DIR__) .
            '/database/migrations/0006-background-jobs.sql'
        )
    );

    echo "Migration completed successfully.\n";
    exit(0);

} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}