CREATE TABLE IF NOT EXISTS cardnews_app_tickets (
    ticket_hash BINARY(32) NOT NULL PRIMARY KEY,
    campaign_date DATE NOT NULL,
    app ENUM('laborconsult', 'safecam') NOT NULL,
    medium ENUM('qr', 'article') NOT NULL,
    issued_at DATETIME NOT NULL,
    reports TINYINT UNSIGNED NOT NULL DEFAULT 0,
    INDEX idx_cardnews_ticket_issued (issued_at)
) ENGINE=InnoDB DEFAULT CHARSET=ascii;

CREATE TABLE IF NOT EXISTS cardnews_app_issue_window (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    minute_start DATETIME NOT NULL,
    salt BINARY(32) NOT NULL,
    source_counts TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=ascii;
