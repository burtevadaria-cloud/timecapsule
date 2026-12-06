<?php

declare(strict_types=1);

namespace App;

use Aws\DynamoDb\DynamoDbClient;
use Aws\DynamoDb\SessionHandler;

class Session
{
    public function __construct(private readonly string $savePath)
    {
    }

    public function start(): void
{
    $config = new Config();

    $driver = $config->getString(
        'SESSION_DRIVER',
        'dynamodb'
    );

    if ($driver === 'dynamodb') {
        $dynamoDb = new DynamoDbClient([
            'region' => $config->getString(
                'AWS_REGION',
                'eu-central-1'
            ),
            'version' => 'latest',
        ]);

        $sessionHandler = SessionHandler::fromClient(
            $dynamoDb,
            [
                'table_name' => $config->getString(
                    'DYNAMODB_SESSION_TABLE',
                    'timecapsule-dev-sessions'
                ),
            ]
        );

        $sessionHandler->register();

    } elseif ($driver === 'file') {
        session_save_path($this->savePath);

    } else {
        throw new \RuntimeException('Unknown session driver');
    }

    session_name('timecapsule_session');

    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

    public function isStarted(): bool
    {
        return session_status() === PHP_SESSION_ACTIVE;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public function remove(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public function regenerate(): void
    {
        session_regenerate_id(true);
    }

    public function flash(string $type, string $message): void
    {
        $messages = $this->get('flash', []);
        $messages[] = [
            'type' => $type,
            'message' => $message
        ];

        $this->set('flash', $messages);
    }

    public function takeFlashes(): array
    {
        if (!$this->isStarted()) {
            return [];
        }

        $messages = $this->get('flash', []);
        $this->remove('flash');

        return $messages;
    }
}
