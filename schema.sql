-- schema.sql : Headphone Finder (MySQL)
-- Optional. db.php creates this table by itself on first run.
-- Use this if you prefer to set things up in phpMyAdmin.

CREATE DATABASE IF NOT EXISTS databrowser CHARACTER SET utf8mb4;
USE databrowser;

CREATE TABLE IF NOT EXISTS headphones (
    id        INT AUTO_INCREMENT PRIMARY KEY,
    brand     VARCHAR(100)  NOT NULL,   -- string property 1
    model     VARCHAR(100)  NOT NULL,   -- string property 2
    price     DECIMAL(8,2)  NOT NULL,   -- number property
    wireless  TINYINT(1)    NOT NULL DEFAULT 0,  -- boolean (Yes / No)
    type      VARCHAR(30)   NOT NULL,   -- category: Over-ear, On-ear, In-ear, Open-ear
    image     VARCHAR(255)  NOT NULL    -- path to the image file
);

INSERT INTO headphones (brand, model, price, wireless, type, image) VALUES
('Sony',           'WH-1000XM6',         399.99, 1, 'Over-ear', 'images/sony-xm6.png'),
('Apple',          'AirPods Pro 2',      249.00, 1, 'In-ear',   'images/airpods-pro.png'),
('Bose',           'QuietComfort Ultra', 429.00, 1, 'Over-ear', 'images/bose-qc-ultra.png'),
('Sennheiser',     'HD 600',             399.95, 0, 'Over-ear', 'images/hd600.png'),
('Audio-Technica', 'ATH-M50x',           149.00, 0, 'Over-ear', 'images/ath-m50x.png'),
('Jabra',          'Elite 10',           199.99, 1, 'In-ear',   'images/jabra-elite.png'),
('Beats',          'Solo 4',             199.99, 1, 'On-ear',   'images/beats-solo.png'),
('SteelSeries',    'Nova Elite',         599.99, 1, 'On-ear',   'images/nova-elite.jpg')
