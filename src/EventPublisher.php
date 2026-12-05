<?php

declare(strict_types=1);

namespace App;

use Aws\Sns\SnsClient;

class EventPublisher
{
    private SnsClient $client;

    public function __construct(
        string $region,
        private readonly string $topicArn
    ) {
        $this->client = new SnsClient([
            'version' => 'latest',
            'region' => $region,
        ]);
    }

    public function capsuleSealed(int $capsuleId): void
    {
        $event = [
            'type' => 'capsule.sealed',
            'capsule_id' => $capsuleId,
        ];

        $this->client->publish([
            'TopicArn' => $this->topicArn,
            'Message' => json_encode(
                $event,
                JSON_THROW_ON_ERROR
            ),
        ]);
    }
}