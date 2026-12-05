<?php

require dirname(__DIR__) . '/vendor/autoload.php';

$app = new App\App(dirname(__DIR__));

$capsules = $app->db->fetchAll(
    "SELECT id, user_id, title, open_at
     FROM capsules
     ORDER BY id DESC
     LIMIT 5"
);

$notifications = $app->db->fetchAll(
    "SELECT id, capsule_id, event_id
     FROM notifications
     ORDER BY id DESC
     LIMIT 10"
);

echo "=== CAPSULES ===\n";
print_r($capsules);

echo "=== NOTIFICATIONS ===\n";
print_r($notifications);