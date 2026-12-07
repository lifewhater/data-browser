<?php
/*
 * db.php
 * The backend: settings, database connection, queries and image upload.
 * index.php loads this file, then uses the $pdo variable and the functions below.
 */

/* ---------- Settings ---------- */

// Which database to use:
//   'sqlite' : no setup, the data is saved in the file data/databrowser.sqlite
//   'mysql'  : XAMPP / MAMP / school server (fill in the 4 lines below)
const DB_DRIVER = 'sqlite';

const DB_HOST = 'localhost';
const DB_NAME = 'databrowser';
const DB_USER = 'root';
const DB_PASS = '';

const SQLITE_FILE   = __DIR__ . '/data/databrowser.sqlite';
const UPLOAD_FOLDER = 'uploads/';               // uploaded images are saved here
const DEFAULT_IMAGE = 'images/no-image.png';    // used when no image is chosen

// The category property: the 4 types of headphones.
const TYPES = ['Over-ear', 'On-ear', 'In-ear', 'Open-ear'];


/* ---------- Connect ---------- */

// "could not find driver" means PHP's database extension is switched off.
// Check for it first and explain how to fix it.
$extension = 'pdo_' . DB_DRIVER;
if (!class_exists('PDO') || !in_array(DB_DRIVER, PDO::getAvailableDrivers())) {
    exit("<h2>The PHP extension <code>$extension</code> is not enabled</h2>
          <p>1. Open your <b>php.ini</b> file (run <code>php --ini</code> to see where it is).<br>
             2. Find the line <code>;extension=$extension</code> and delete the <code>;</code> at the start.<br>
             3. Save the file and restart PHP (or Apache).</p>
          <p>Or change <code>DB_DRIVER</code> at the top of db.php to the other database.</p>");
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
    exit('<h2>Could not connect to the database</h2><p>' . h($e->getMessage()) .
         '</p><p>Check the settings at the top of db.php.</p>');
}

// Throw an error when a query fails, and return rows as ['column' => value].
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

// The very first time, the table does not exist yet: create it and add sample data.
try {
    $pdo->query('SELECT 1 FROM headphones LIMIT 1');
} catch (PDOException $e) {
    createTable($pdo);
}


/* ---------- Table setup ---------- */

function createTable($pdo)
{
    // The auto-increment id is written differently in MySQL and SQLite.
    $id = DB_DRIVER === 'mysql' ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';

    $pdo->exec("CREATE TABLE headphones (
        id       $id,
        brand    VARCHAR(100) NOT NULL,   -- string 1
        model    VARCHAR(100) NOT NULL,   -- string 2
        price    DECIMAL(8,2) NOT NULL,   -- number
        wireless TINYINT(1)   NOT NULL,   -- boolean: 1 = Yes, 0 = No
        type     VARCHAR(30)  NOT NULL,   -- category
        image    VARCHAR(255) NOT NULL    -- path to the image file
    )");

    // Sample data. Prices are rough US retail prices.
    $samples = [
        ['brand' => 'Sony',           'model' => 'WH-1000XM6',         'price' => 399.99, 'wireless' => 1, 'type' => 'Over-ear', 'image' => 'images/sony-xm6.png'],
        ['brand' => 'Apple',          'model' => 'AirPods Pro 2',      'price' => 249.00, 'wireless' => 1, 'type' => 'In-ear',   'image' => 'images/airpods-pro.png'],
        ['brand' => 'Bose',           'model' => 'QuietComfort Ultra', 'price' => 429.00, 'wireless' => 1, 'type' => 'Over-ear', 'image' => 'images/bose-qc-ultra.png'],
        ['brand' => 'Sennheiser',     'model' => 'HD 600',             'price' => 399.95, 'wireless' => 0, 'type' => 'Over-ear', 'image' => 'images/hd600.png'],
        ['brand' => 'Audio-Technica', 'model' => 'ATH-M50x',           'price' => 149.00, 'wireless' => 0, 'type' => 'Over-ear', 'image' => 'images/ath-m50x.png'],
        ['brand' => 'Jabra',          'model' => 'Elite 10',           'price' => 199.99, 'wireless' => 1, 'type' => 'In-ear',   'image' => 'images/jabra-elite.png'],
        ['brand' => 'Beats',          'model' => 'Solo 4',             'price' => 199.99, 'wireless' => 1, 'type' => 'On-ear',   'image' => 'images/beats-solo.png'],
        ['brand' => 'SteelSeries',    'model' => 'Nova Elite',         'price' => 599.99, 'wireless' => 1, 'type' => 'On-ear',   'image' => 'images/nova-elite.jpg'],
        ];
    foreach ($samples as $item) {
        insertItem($pdo, $item);
    }
}


/* ---------- Queries ---------- */
// Every query that uses user input is a prepared statement (the ? marks).
// The values are sent separately from the SQL, so they can never change it (no SQL injection).

// All items. $sort is 'brand' (A to Z) or 'id' (default order).
function getAll($pdo, $sort)
{
    $orderBy = $sort === 'brand' ? 'LOWER(brand), LOWER(model)' : 'id';
    return $pdo->query("SELECT * FROM headphones ORDER BY $orderBy")->fetchAll();
}

function getOne($pdo, $id)
{
    $stmt = $pdo->prepare('SELECT * FROM headphones WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch();     // the row, or false if there is none
}

function insertItem($pdo, $item)
{
    $stmt = $pdo->prepare('INSERT INTO headphones (brand, model, price, wireless, type, image)
                           VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute([$item['brand'], $item['model'], $item['price'], $item['wireless'], $item['type'], $item['image']]);
    return $pdo->lastInsertId();
}

function updateItem($pdo, $id, $item)
{
    $stmt = $pdo->prepare('UPDATE headphones
                           SET brand = ?, model = ?, price = ?, wireless = ?, type = ?, image = ?
                           WHERE id = ?');
    $stmt->execute([$item['brand'], $item['model'], $item['price'], $item['wireless'], $item['type'], $item['image'], $id]);
}

function deleteItem($pdo, $id)
{
    $stmt = $pdo->prepare('DELETE FROM headphones WHERE id = ?');
    $stmt->execute([$id]);
}


/* ---------- Form checks ---------- */

// Reads the 5 form fields. Returns the clean item and a list of error messages.
// The HTML form checks these too, but the server must check again (browser checks are easy to skip).
function readForm($post)
{
    $item = [
        'brand'    => trim($post['brand'] ?? ''),
        'model'    => trim($post['model'] ?? ''),
        'price'    => $post['price'] ?? '',
        'wireless' => ($post['wireless'] ?? '') === '1' ? 1 : 0,
        'type'     => $post['type'] ?? '',
    ];

    $errors = [];
    if ($item['brand'] === '' || strlen($item['brand']) > 100) $errors[] = 'Brand is required (max 100 characters).';
    if ($item['model'] === '' || strlen($item['model']) > 100) $errors[] = 'Model is required (max 100 characters).';
    if (!is_numeric($item['price']) || $item['price'] < 0)     $errors[] = 'Price must be a number, 0 or more.';
    if (!in_array($item['type'], TYPES))                        $errors[] = 'Pick a type from the list.';

    $item['price'] = round((float) $item['price'], 2);
    return [$item, $errors];
}


/* ---------- Image upload (server side) ---------- */

// Saves the uploaded file in uploads/ and returns its path, for example "uploads/img_6750a1b2c3d4e.png".
// Returns null if no file was chosen, and false if the file is not a valid image.
function uploadImage()
{
    $file = $_FILES['image'] ?? null;
    if ($file === null || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 2 * 1024 * 1024) {
        return false;
    }

    // getimagesize() looks inside the file, so a renamed .php file is rejected.
    // We also pick the file extension ourselves instead of trusting the file name.
    $info = getimagesize($file['tmp_name']);
    $extensions = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
    if ($info === false || !isset($extensions[$info[2]])) {
        return false;
    }

    // uniqid() gives a unique name, so two uploads never overwrite each other.
    $path = UPLOAD_FOLDER . uniqid('img_') . '.' . $extensions[$info[2]];
    if (!move_uploaded_file($file['tmp_name'], __DIR__ . '/' . $path)) {
        return false;
    }
    return $path;
}

// Deletes an uploaded image file. Sample images in images/ are never deleted.
function deleteImage($path)
{
    if (str_starts_with($path, UPLOAD_FOLDER) && is_file(__DIR__ . '/' . $path)) {
        unlink(__DIR__ . '/' . $path);
    }
}


/* ---------- Helper ---------- */

// Escape text before printing it in HTML, so data like "<script>" shows as text and never runs.
function h($text)
{
    return htmlspecialchars((string) $text);
}
