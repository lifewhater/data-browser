# Headphone Finder (Data Browser project)

A PHP, HTML and CSS data browser for a collection of headphones.

## Main files (all the logic)

| File | What it does |
|------|--------------|
| `index.php` | The page. Part 1 (PHP) handles sorting and the insert, update and delete forms. Part 2 (HTML) shows the item, the buttons and the insert form. |
| `db.php` | Backend: settings, database connection, table setup, queries, form checks, image upload |
| `style.css` | All the styling (works on desktop and phone) |

## Supporting files

- `schema.sql` : the MySQL table and sample rows (optional, `db.php` creates them itself)
- `images/` : sample pictures for the starting items, plus `no-image.png`
- `uploads/` : images you upload when adding or editing an item are saved here
- `data/` : the SQLite database file is created here when SQLite is used

## Properties of each item

| Requirement | Field | Example |
|-------------|-------|---------|
| String 1 | Brand | Sony |
| String 2 | Model | WH-1000XM5 |
| Number | Price (USD) | 399.99 |
| Boolean (two options) | Wireless (Yes / No) | Yes |
| Category | Type (Over-ear, On-ear, In-ear, Open-ear) | Over-ear |
| Image | Picture file | uploads/img_6750a1b2c3d4e.png |

## How to run

### Option A: no database server (SQLite, easiest)
Leave `DB_DRIVER = 'sqlite'` in `db.php` and run from inside the folder:
```
php -S localhost:8000
```
Then open `http://localhost:8000`.

### Option B: XAMPP / MAMP with MySQL
1. Copy the `data-browser` folder into `htdocs`.
2. Start Apache and MySQL.
3. In `db.php` set `const DB_DRIVER = 'mysql';` and check `DB_USER` / `DB_PASS` (XAMPP default is `root` with an empty password).
4. Open `http://localhost/data-browser/`. The `databrowser` database and `headphones` table are created and filled with 10 sample items the first time.

### "could not find driver"
This means PHP's database extension is switched off. The page now tells you which one (`pdo_sqlite` or `pdo_mysql`). To fix it:
1. Run `php --ini` to see which `php.ini` file is used (on XAMPP it is `C:\xampp\php\php.ini`).
2. Open it, find `;extension=pdo_sqlite` (or `;extension=pdo_mysql`) and delete the `;` at the start.
3. Save and restart PHP or Apache.

If there is no `php.ini` yet, copy `php.ini-development` to `php.ini` in the PHP folder first.

Make sure the web server can write to `uploads/` (and `data/` for SQLite).

## Features checklist

- First, Previous, Next, Last buttons and "Item X of Y"
- Edit toggle switch: Edit off shows the item, Edit on turns the fields into a form with Save
- Insert form with image upload, saved to the database and the `uploads/` folder
- Delete removes the row from the table and its uploaded image from the server
- Sort by Brand A to Z, or back to default order (by id)
- Data is saved in the database, so it is still there after closing the browser; your sort choice is kept in the PHP session
- Server side checks: required fields, price is a number, valid category, real image type, 2 MB limit

Note: sample prices are rough US retail prices and the sample pictures are simple drawings, not product photos.
