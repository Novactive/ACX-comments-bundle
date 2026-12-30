-- MySQL et PostgreSQL : passage de 1.0.0 à 1.1.0
ALTER TABLE acme_comment ADD COLUMN parent_id INT DEFAULT NULL;
ALTER TABLE acme_comment ADD COLUMN email VARCHAR(190) NOT NULL DEFAULT '';
ALTER TABLE acme_comment ADD COLUMN website VARCHAR(255) DEFAULT NULL;
CREATE INDEX acme_comment_parent ON acme_comment (parent_id);
