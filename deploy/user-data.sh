#!/bin/bash
set -Eeuo pipefail
umask 022

exec > >(tee -a /var/log/timecapsule-deploy.log) 2>&1

echo "=== TimeCapsule Lab7 deployment ==="

APP_DIR="/var/www/timecapsule"
REGION="eu-central-1"
BRANCH="lab7-recovery"
COMMIT="844b124d7d36b930f599f1916052f88c8bbb78c9"

cd "$APP_DIR"

# Stop web traffic during deployment
systemctl stop nginx

# Download the selected version
runuser -u ec2-user -- git fetch origin "$BRANCH"

runuser -u ec2-user -- git reset --hard "$COMMIT"

# Configure SNS
ACCOUNT_ID=$(aws sts get-caller-identity \
    --query Account --output text \
    --region "$REGION")

TOPIC_ARN="arn:aws:sns:${REGION}:${ACCOUNT_ID}:timecapsule-dev-events"

test -s .env

sed -i '/^SNS_EVENTS_TOPIC_ARN=/d' .env

printf '\nSNS_EVENTS_TOPIC_ARN=%s\n' "$TOPIC_ARN" >> .env

chown ec2-user:apache .env
chmod 640 .env

# Install dependencies
runuser -u ec2-user -- composer install \
    --no-dev \
    --optimize-autoloader \
    --no-interaction

# Fix application permissions
find src views public vendor bin database \
    -type d -exec chmod 755 {} +

find src views public vendor bin database \
    -type f -name '*.php' -exec chmod 644 {} +

runuser -u ec2-user -- git ls-files -z \
    -- src views public database bin \
    | xargs -0 -r chmod a+r

# Validate PHP syntax
php -l src/App.php
php -l src/EventPublisher.php
php -l src/Controllers/CapsuleController.php
php -l src/Storage.php

# Start services
systemctl restart php-fpm
systemctl start nginx

# Check application health
curl --fail --retry 5 --retry-delay 5 \
    --max-time 10 http://127.0.0.1/health

echo "=== Deployment completed successfully ==="