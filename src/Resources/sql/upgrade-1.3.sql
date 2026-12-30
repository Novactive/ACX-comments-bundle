-- MySQL et PostgreSQL : passage de 1.1.0 ou 1.2.0 à 1.3.0
CREATE TABLE acme_comment_content_type (
    content_type_id INT NOT NULL,
    enabled SMALLINT NOT NULL,
    PRIMARY KEY (content_type_id)
);
