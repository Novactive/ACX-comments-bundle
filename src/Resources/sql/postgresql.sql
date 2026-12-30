CREATE TABLE acx_comment (
    id SERIAL PRIMARY KEY,
    content_id INT NOT NULL,
    parent_id INT DEFAULT NULL,
    author VARCHAR(80) NOT NULL,
    email VARCHAR(190) NOT NULL,
    website VARCHAR(255) DEFAULT NULL,
    body TEXT NOT NULL,
    status SMALLINT NOT NULL DEFAULT 0,
    created_at INT NOT NULL,
    akismet_data TEXT DEFAULT NULL
);
CREATE INDEX acx_comment_thread ON acx_comment (content_id, status, created_at);
CREATE INDEX acx_comment_status ON acx_comment (status, created_at);
CREATE INDEX acx_comment_parent ON acx_comment (parent_id);

CREATE TABLE acx_comment_setting (
    site_access VARCHAR(190) NOT NULL DEFAULT '',
    content_type_id INT NOT NULL,
    enabled SMALLINT NOT NULL,
    PRIMARY KEY (site_access, content_type_id)
);

CREATE TABLE acx_comment_option (
    name VARCHAR(64) NOT NULL,
    value TEXT NOT NULL,
    PRIMARY KEY (name)
);
