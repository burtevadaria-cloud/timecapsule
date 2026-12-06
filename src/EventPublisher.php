<?php

declare(strict_types=1);

namespace App;

use Aws\Sns\SnsClient;

class EventPublisher
{
    private ?SnsClient $client = null;
    private string $driver;

    public function __construct(
        string $region,
        private readonly string $topicArn
    ) {
        $config = new Config();

        $this->driver = $config->getString(
            'EVENTS_DRIVER',
            'sns'
        );

        if ($this->driver === 'sns') {
            $this->client = new SnsClient([
                'version' => 'latest',
                'region' => $region,
            ]);
        } elseif ($this->driver !== 'local') {
            throw new \RuntimeException('Unknown events driver');
        }
    }

    public function capsuleSealed(int $capsuleId): void
    {
        $event = [
            'type' => 'capsule.sealed',
            'capsule_id' => $capsuleId,
        ];

        $message = json_encode(
            $event,
            JSON_THROW_ON_ERROR
        );

        if ($this->driver === 'local') {
            error_log($message);
            return;
        }

        $this->client->publish([
            'TopicArn' => $this->topicArn,
            'Message' => $message,
        ]);
    }
}
