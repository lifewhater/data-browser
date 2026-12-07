<?php
// db.php - database connection, queries, upload handling

// 'sqlite' works with no setup. switch to 'mysql' for XAMPP
const DB_DRIVER = 'sqlite';

const DB_HOST = 'localhost';
const DB_NAME = 'databrowser';
const DB_USER = 'root';
const DB_PASS = '';

const SQLITE_FILE = __DIR__ . '/data/databrowser.sqlite';
const UPLOAD_FOLDER = 'uploads/';
const DEFAULT_IMAGE = 'images/no-image.png';

const TYPES = ['Over-ear', 'On-ear', 'In-ear', 'Open-ear'];

if (!class_exists('PDO') || !in_array(DB_DRIVER, PDO::getAvailableDrivers())) {
    exit('pdo_' . DB_DRIVER . ' is not enabled. Uncomment ;extension=pdo_' . DB_DRIVER .
         ' in php.ini and restart PHP.');
}

try {
    if (DB_DRIVER === 'mysql') {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';charset=utf8mb4', DB_USER, DB_PASS);
        $pdo->exec('CREATE DATABASE IF NOT EXISTS ' . DB_NAME);
        $pdo->exec('USE ' . DB_NAME);
    } else {
        $pdo = new PDO('sqlite:' . SQLITE_FILE);
    }
} catch (PDOException $e) {
    exit('Database connection failed: ' . h($e->getMessage()));
}

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

// first run: table doesn't exist yet
try {
    $pdo->query('SELECT 1 FROM headphones LIMIT 1');
} catch (PDOException $e) {
    createTable($pdo);
}

function createTable($pdo) {
    $id = DB_DRIVER === 'mysql' ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';

    $pdo->exec("CREATE TABLE headphones (
        id $id,
        brand VARCHAR(100) NOT NULL,
        model VARCHAR(100) NOT NULL,
        price DECIMAL(8,2) NOT NULL,
        wireless TINYINT(1) NOT NULL,
        type VARCHAR(30) NOT NULL,
        image VARCHAR(255) NOT NULL
    )");

    $samples = [
        ['brand' => 'Sony', 'model' => 'WH-1000XM6', 'price' => 399.99, 'wireless' => 1, 'type' => 'Over-ear', 'image' => 'images/sony-xm6.png'],
        ['brand' => 'Apple', 'model' => 'AirPods Pro 2', 'price' => 249.00, 'wireless' => 1, 'type' => 'In-ear', 'image' => 'images/airpods-pro.png'],
        ['brand' => 'Bose', 'model' => 'QuietComfort Ultra', 'price' => 429.00, 'wireless' => 1, 'type' => 'Over-ear', 'image' => 'images/bose-qc-ultra.png'],
        ['brand' => 'Sennheiser', 'model' => 'HD 600', 'price' => 399.95, 'wireless' => 0, 'type' => 'Over-ear', 'image' => 'images/hd600.png'],
        ['brand' => 'Audio-Technica', 'model' => 'ATH-M50x', 'price' => 149.00, 'wireless' => 0, 'type' => 'Over-ear', 'image' => 'images/ath-m50x.png'],
        ['brand' => 'Jabra', 'model' => 'Elite 10', 'price' => 199.99, 'wireless' => 1, 'type' => 'In-ear', 'image' => 'images/jabra-elite.png'],
        ['brand' => 'Beats', 'model' => 'Solo 4', 'price' => 199.99, 'wireless' => 1, 'type' => 'On-ear', 'image' => 'images/beats-solo.png'],
        ['brand' => 'SteelSeries', 'model' => 'Nova Elite', 'price' => 599.99, 'wireless' => 1, 'type' => 'On-ear', 'image' => 'images/nova-elite.jpg'],
    ];
    foreach ($samples as $item) {
        insertItem($pdo, $item);
    }
}

function getAll($pdo, $sort) {
    $orderBy = $sort === 'brand' ? 'LOWER(brand), LOWER(model)' : 'id';
    return $pdo->query("SELECT * FROM headphones ORDER BY $orderBy")->fetchAll();
}

function getOne($pdo, $id) {
    $stmt = $pdo->prepare('SELECT * FROM headphones WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch();  // false if not found
}

function insertItem($pdo, $item) {
    $stmt = $pdo->prepare('INSERT INTO headphones (brand, model, price, wireless, type, image) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute([$item['brand'], $item['model'], $item['price'], $item['wireless'], $item['type'], $item['image']]);
    return $pdo->lastInsertId();
}

function updateItem($pdo, $id, $item) {
    $stmt = $pdo->prepare('UPDATE headphones SET brand = ?, model = ?, price = ?, wireless = ?, type = ?, image = ? WHERE id = ?');
    $stmt->execute([$item['brand'], $item['model'], $item['price'], $item['wireless'], $item['type'], $item['image'], $id]);
}

function deleteItem($pdo, $id) {
    $stmt = $pdo->prepare('DELETE FROM headphones WHERE id = ?');
    $stmt->execute([$id]);
}

// validate form input (server side, since browser checks can be bypassed)
function readForm($post) {
    $item = [
        'brand' => trim($post['brand'] ?? ''),
        'model' => trim($post['model'] ?? ''),
        'price' => $post['price'] ?? '',
        'wireless' => ($post['wireless'] ?? '') === '1' ? 1 : 0,
        'type' => $post['type'] ?? '',
    ];

    $errors = [];
    if ($item['brand'] === '' || strlen($item['brand']) > 100) {
        $errors[] = 'Brand is required (max 100 characters).';
    }
    if ($item['model'] === '' || strlen($item['model']) > 100) {
        $errors[] = 'Model is required (max 100 characters).';
    }
    if (!is_numeric($item['price']) || $item['price'] < 0) {
        $errors[] = 'Price must be a number, 0 or more.';
    }
    if (!in_array($item['type'], TYPES)) {
        $errors[] = 'Pick a type from the list.';
    }

    $item['price'] = round((float) $item['price'], 2);
    return [$item, $errors];
}

// returns the saved path, null if nothing was uploaded, false if invalid
function uploadImage() {
    $file = $_FILES['image'] ?? null;
    if ($file === null || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 2 * 1024 * 1024) {
        return false;
    }

    // check the actual file contents, not just the extension
    $info = getimagesize($file['tmp_name']);
    $extensions = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
    if ($info === false || !isset($extensions[$info[2]])) {
        return false;
    }

    $path = UPLOAD_FOLDER . uniqid('img_') . '.' . $extensions[$info[2]];
    if (!move_uploaded_file($file['tmp_name'], __DIR__ . '/' . $path)) {
        return false;
    }
    return $path;
}

// only deletes files in uploads/, never the sample images
function deleteImage($path) {
    if (str_starts_with($path, UPLOAD_FOLDER) && is_file(__DIR__ . '/' . $path)) {
        unlink(__DIR__ . '/' . $path);
    }
}

function h($text) {
    return htmlspecialchars((string) $text);
}
