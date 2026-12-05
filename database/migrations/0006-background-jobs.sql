ALTER TABLE notifications
ADD COLUMN IF NOT EXISTS event_id TEXT;

CREATE UNIQUE INDEX IF NOT EXISTS notifications_event_id_uidx
ON notifications (event_id);