<?php

declare(strict_types=1);

namespace App;

use Aws\S3\S3Client;

class Storage
{
    private ?S3Client $client = null;
    private string $bucket;
    private string $driver;

    public function __construct(
        private readonly string $directory = ''
    ) {
        $config = new Config();

        $this->driver = $config->getString(
            'STORAGE_DRIVER',
            's3'
        );

        $this->bucket = $config->getString(
            'S3_BUCKET',
            'timecapsule-dev-uploads-burtevadaria'
        );

        if ($this->driver === 's3') {
            $this->client = new S3Client([
                'version' => 'latest',
                'region' => $config->getString(
                    'AWS_REGION',
                    'eu-central-1'
                ),
            ]);
        } elseif ($this->driver !== 'local') {
            throw new \RuntimeException('Unknown storage driver');
        }
    }

    public function save(
        array $uploadedFile,
        string $extension
    ): string {
        $storedName = bin2hex(random_bytes(16))
            . '.' . $extension;

        if ($this->driver === 'local') {
            if (!move_uploaded_file(
                $uploadedFile['tmp_name'],
                $this->directory . '/' . $storedName
            )) {
                throw new \RuntimeException('Upload failed');
            }

            return $storedName;
        }

        $contentType =
            mime_content_type($uploadedFile['tmp_name'])
            ?: 'application/octet-stream';

        $this->client->putObject([
            'Bucket' => $this->bucket,
            'Key' => 'uploads/' . $storedName,
            'SourceFile' => $uploadedFile['tmp_name'],
            'ContentType' => $contentType,
        ]);

        return $storedName;
    }

    public function delete(?string $storedName): void
    {
        if (!$storedName) {
            return;
        }

        if ($this->driver === 'local') {
            $path = $this->directory . '/'
                . basename($storedName);

            if (is_file($path)) {
                unlink($path);
            }

            return;
        }

        $this->client->deleteObject([
            'Bucket' => $this->bucket,
            'Key' => 'uploads/' . basename($storedName),
        ]);
    }

    public function stream(
        string $storedName,
        string $mime,
        string $downloadName,
        string $disposition
    ): void {
        $asciiName = preg_replace(
            '/[^A-Za-z0-9._ -]/',
            '_',
            $downloadName
        );

        $contentDisposition = sprintf(
            '%s; filename="%s"; filename*=UTF-8\'\'%s',
            $disposition,
            $asciiName,
            rawurlencode($downloadName)
        );

        if ($this->driver === 'local') {
            $path = $this->directory . '/'
                . basename($storedName);

            if (!is_file($path)) {
                throw new \App\Http\HttpException(404);
            }

            header('Content-Type: ' . $mime);
            header('Content-Disposition: ' . $contentDisposition);

            readfile($path);
            exit;
        }

        $cmd = $this->client->getCommand('GetObject', [
            'Bucket' => $this->bucket,
            'Key' => 'uploads/' . basename($storedName),
            'ResponseContentType' => $mime,
            'ResponseContentDisposition' => $contentDisposition,
        ]);

        $request = $this->client->createPresignedRequest(
            $cmd,
            '+5 minutes'
        );

        header('Location: ' . (string) $request->getUri(), true, 302);
        exit;
    }
}
