-- MySQL et PostgreSQL : passage de 1.3.0 à 2.0.0 (renommage du bundle)
ALTER TABLE acme_comment RENAME TO acx_comment;
ALTER TABLE acme_comment_content_type RENAME TO acx_comment_content_type;
