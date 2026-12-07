<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Config;
use App\Validation\CapsuleValidator;
use App\ImageModerator;
use Aws\MockHandler;
use Aws\Result;
use Aws\Command;
use Aws\Exception\AwsException;
use Aws\Rekognition\RekognitionClient;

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

// Image moderation tests

$mock = new MockHandler();

$mock->append(
    new Result([
        'ModerationLabels' => [],
    ]),

    new Result([
        'ModerationLabels' => [
            [
                'Name' => 'Weapons',
                'Confidence' => 98.5,
            ],
        ],
    ]),

    new AwsException(
        'Access denied',
        new Command('DetectModerationLabels'),
        ['code' => 'AccessDeniedException']
    )
);

$client = new RekognitionClient([
    'version' => 'latest',
    'region' => 'eu-central-1',
    'credentials' => false,
    'handler' => $mock,
    'retries' => 0,
]);

$moderator = new ImageModerator($config, $client);

$tempImage = tempnam(sys_get_temp_dir(), 'moderation_');

if ($tempImage === false) {
    throw new RuntimeException('Cannot create test file');
}

file_put_contents(
    $tempImage,
    base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwC'
        . 'AAAAC0lEQVR42mP8/x8AAwMCAO+jR1sAAAAASUVORK5CYII='
    )
);

try {
    putenv('REKOGNITION_ENABLED=false');

    check(
        'Disabled moderation allows images',
        $moderator->check($tempImage, 'image/png') === null
    );

    putenv('REKOGNITION_ENABLED=true');
    putenv('REKOGNITION_MIN_CONFIDENCE=70');

    check(
        'PDF bypasses image moderation',
        $moderator->check($tempImage, 'application/pdf') === null
    );

    check(
        'GIF is rejected when moderation is enabled',
        $moderator->check($tempImage, 'image/gif')
            === 'Image moderation supports only JPG and PNG files.'
    );

    check(
        'WEBP is rejected when moderation is enabled',
        $moderator->check($tempImage, 'image/webp')
            === 'Image moderation supports only JPG and PNG files.'
    );

    check(
        'Safe image is accepted',
        $moderator->check($tempImage, 'image/png') === null
    );

    check(
        'Inappropriate image is rejected',
        $moderator->check($tempImage, 'image/png')
            === 'Image rejected: inappropriate content detected.'
    );

    check(
        'Rekognition failure blocks image upload',
        $moderator->check($tempImage, 'image/png')
            === 'Image moderation is temporarily unavailable. '
                . 'Please try again later or remove the attachment.'
    );

} finally {
    unlink($tempImage);
    putenv('REKOGNITION_ENABLED');
    putenv('REKOGNITION_MIN_CONFIDENCE');
}

// Test results

echo "\n------------------------------\n";
echo "Passed: $passed\n";
echo "Failed: $failed\n";
echo "------------------------------\n";

exit($failed > 0 ? 1 : 0);
