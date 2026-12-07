<?php

declare(strict_types=1);

namespace App;

use Aws\Rekognition\RekognitionClient;
use Throwable;

class ImageModerator
{
    public function __construct(
    private readonly Config $config,
    private readonly ?RekognitionClient $client = null
) {
}

    public function check(string $path, string $mime): ?string
    {
        if (!$this->config->getBool('REKOGNITION_ENABLED', false)) {
            return null;
        }

        // Non-image attachments are not moderated.
        if (!str_starts_with($mime, 'image/')) {
            return null;
        }

        // Rekognition supports only JPEG and PNG.
        if (!in_array($mime, ['image/jpeg', 'image/png'], true)) {
            return 'Image moderation supports only JPG and PNG files.';
        }

        try {
            $bytes = file_get_contents($path);

            if ($bytes === false || $bytes === '') {
                throw new \RuntimeException('Cannot read image');
            }

            if (strlen($bytes) > 5 * 1024 * 1024) {
                return 'Image must be at most 5 MB.';
            }

            $confidence = $this->config->getFloat(
                'REKOGNITION_MIN_CONFIDENCE',
                70.0
            );

            $client = $this->client ?? new RekognitionClient([
                'version' => 'latest',
                'region' => $this->config->getString('AWS_REGION'),
                'endpoint' => $this->config->getString(
                    'REKOGNITION_ENDPOINT'
                ),
                'retries' => 0,
                'http' => [
                    'connect_timeout' => 3,
                    'timeout' => 5,
                ],
            ]);

            $startedAt = microtime(true);

            $result = $client->detectModerationLabels([
                'Image' => [
                    'Bytes' => $bytes,
                ],
                'MinConfidence' => $confidence,
            ]);

            $labels = $result['ModerationLabels'] ?? [];

            $duration = round(
                (microtime(true) - $startedAt) * 1000,
                2
            );

            error_log('[Rekognition] ' . json_encode([
                'status' => $labels === [] ? 'allowed' : 'blocked',
                'duration_ms' => $duration,
                'labels' => $labels,
            ]));

            if ($labels !== []) {
                return 'Image rejected: inappropriate content detected.';
            }

            return null;

        } catch (Throwable $e) {
            error_log(
                '[Rekognition] Moderation failed: ' .
                $e->getMessage()
            );

            return 'Image moderation is temporarily unavailable. '
                . 'Please try again later or remove the attachment.';
        }
    }
}