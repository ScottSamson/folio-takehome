ALTER TABLE documents ADD COLUMN slug TEXT NULL;
CREATE UNIQUE INDEX idx_documents_slug ON documents(slug);
