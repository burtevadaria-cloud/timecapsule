<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Config;
use App\Validation\CapsuleValidator;

$passed = 0;
$failed = 0;

function check(string $name, bool $condition): void
{
    global $passed, $failed;

    if ($condition) {
        echo "[PASS] $name\n";
        $passed++;
    } else {
        echo "[FAIL] $name\n";
        $failed++;
    }
}

// Configuration tests

$config = new Config();

putenv('TEST_APP_VERSION=abc1234');
putenv('TEST_PORT=5432');
putenv('TEST_ENABLED=true');
putenv('TEST_DISABLED=false');

check(
    'Config reads environment variable',
    $config->getString('TEST_APP_VERSION') === 'abc1234'
);

check(
    'Config returns default value',
    $config->getString('TEST_MISSING', 'default') === 'default'
);

check(
    'Config reads integer',
    $config->getInt('TEST_PORT', 0) === 5432
);

check(
    'Config reads true boolean',
    $config->getBool('TEST_ENABLED') === true
);

check(
    'Config reads false boolean',
    $config->getBool('TEST_DISABLED') === false
);

// Capsule validation tests

$validator = new CapsuleValidator(5);

$validData = [
    'title' => 'Test capsule',
    'message' => 'CI/CD test message',
    'open_at' => gmdate('Y-m-d\TH:i', time() + 86400),
    'recipient_email' => 'test@example.com',
    'is_public' => false,
];

[, $errors] = $validator->validate($validData, null);

check(
    'Valid capsule passes validation',
    empty($errors)
);

[, $errors] = $validator->validate(
    array_merge($validData, ['title' => '']),
    null
);

check(
    'Empty title is rejected',
    isset($errors['title'])
);

[, $errors] = $validator->validate(
    array_merge($validData, ['message' => '']),
    null
);

check(
    'Empty message is rejected',
    isset($errors['message'])
);

[, $errors] = $validator->validate(
    array_merge($validData, [
        'open_at' => gmdate('Y-m-d\TH:i', time() - 86400)
    ]),
    null
);

check(
    'Past opening date is rejected',
    isset($errors['open_at'])
);

[, $errors] = $validator->validate(
    array_merge($validData, [
        'recipient_email' => 'invalid-email'
    ]),
    null
);

check(
    'Invalid email is rejected',
    isset($errors['recipient_email'])
);

check(
    'PNG attachment type is supported',
    isset(CapsuleValidator::ALLOWED_MIME_TYPES['image/png'])
);

check(
    'Executable attachment type is rejected',
    !isset(CapsuleValidator::ALLOWED_MIME_TYPES['application/x-msdownload'])
);

// Test results

echo "\n------------------------------\n";
echo "Passed: $passed\n";
echo "Failed: $failed\n";
echo "------------------------------\n";

exit($failed > 0 ? 1 : 0);
