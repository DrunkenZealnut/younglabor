CREATE TABLE IF NOT EXISTS cardnews_app_visits (
    campaign_date DATE NOT NULL,
    app ENUM('laborconsult', 'safecam') NOT NULL,
    medium ENUM('qr', 'article') NOT NULL,
    visit_token BINARY(16) NOT NULL,
    store_clicks TINYINT UNSIGNED NOT NULL DEFAULT 0,
    visible_seconds SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (campaign_date, app, medium, visit_token)
) ENGINE=InnoDB DEFAULT CHARSET=ascii;
