-- Adds optional publish gate to documents.
-- NULL means publish immediately; a future timestamp means hold until then.
-- Stored as local time (America/Chicago) to match PHP's date() comparisons.
ALTER TABLE documents ADD COLUMN publish_at TEXT NULL;
