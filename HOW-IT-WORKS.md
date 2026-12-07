# How the Headphone Finder Data Browser Works

This guide explains how the files connect and the logic behind each feature, so you can walk an instructor through the code.

---

## 1. The big picture

The app is a classic server-rendered PHP website. There is no JavaScript framework. Every click does one of two things:

1. **Follows a link** (a `GET` request), for example `index.php?i=3` to go to item 4.
2. **Submits a form** (a `POST` request), for example the "Add to collection" form.

Either way, the browser asks the server for `index.php`. PHP runs from top to bottom, talks to the database through `db.php`, builds the HTML, and sends a brand new page back.

```
 Browser                         Server
 -------                         ------
 click link / submit form  --->  index.php
                                    |  require db.php   (connects, gives $pdo)
                                    |  read $_GET / $_POST / $_SESSION
                                    |  run SQL through PDO  ---> database (SQLite file or MySQL)
                                    |  save uploaded image  ---> uploads/
                                    v
 new HTML page            <---   HTML (links style.css, images/..., uploads/...)
```

---

## 2. The files

| File / folder | Role |
|---|---|
| `index.php` | Part 1 (PHP at the top): sorting and the insert, update and delete forms. Part 2 (HTML below): shows the current item, the buttons and the insert form. |
| `db.php` | Settings, the database connection (`$pdo`), table creation with sample data, every SQL query, form checks, image upload and delete, and the `h()` escape helper. |
| `style.css` | All the styling, including the Edit on/off switch and the read-only look of the form. |
| `schema.sql` | Optional MySQL script for phpMyAdmin. Not used at runtime, because `db.php` builds the table itself. |
| `images/` | Pictures for the 10 sample headphones, plus `no-image.png` for items added without a picture. |
| `uploads/` | Images uploaded through the forms. `uploads/.htaccess` turns PHP off there, so an upload can never run as code. |
| `data/` | The SQLite database file `databrowser.sqlite`. `data/.htaccess` stops anyone downloading it. |

**Key idea:** the database never holds the image itself. It holds a **path** (text) such as `images/hd600.png` or `uploads/img_6750a1b2c3d4e.png`, and the browser loads that file as a normal image.

---

## 3. The data model

One table called `headphones`, created by `createTable()` in `db.php`.

| Column | Type | Requirement |
|---|---|---|
| `id` | auto-increment primary key | The default order |
| `brand` | VARCHAR(100) | String 1 (used for the A to Z sort) |
| `model` | VARCHAR(100) | String 2 |
| `price` | DECIMAL(8,2) | Number |
| `wireless` | TINYINT(1), 1 or 0 | Boolean (Yes / No) |
| `type` | VARCHAR(30) | Category: Over-ear, On-ear, In-ear, Open-ear |
| `image` | VARCHAR(255) | Path to the image file |

The list of categories lives in one place, the `TYPES` constant in `db.php`. Both dropdowns are built by looping over `TYPES`, and `readForm()` checks against it.

---

## 4. `db.php`, top to bottom

`db.php` is not only functions. When `index.php` does `require 'db.php';`, the code at the top **runs straight away**:

1. **Settings:** `DB_DRIVER` is `'sqlite'` (no setup) or `'mysql'` (XAMPP). The MySQL login is below it.
2. **Driver check:** `PDO::getAvailableDrivers()` lists the databases PHP can talk to. If ours is missing, the page explains which line of `php.ini` to change (for example `;extension=pdo_sqlite`) and stops. This is the fix for the "could not find driver" error.
3. **Connect:** `new PDO(...)` opens the SQLite file, or connects to MySQL and runs `CREATE DATABASE IF NOT EXISTS` and `USE`. The result is stored in `$pdo`. A wrong password shows a short "Could not connect" message.
4. **Two settings on `$pdo`:** `ERRMODE_EXCEPTION` (a failed query throws an error instead of failing silently) and `FETCH_ASSOC` (rows come back as `$row['brand']`).
5. **First run:** it tries `SELECT 1 FROM headphones`. If that fails, the table does not exist yet, so `createTable()` makes it and inserts the 10 sample headphones (using `insertItem()`, the same function the form uses). After that, the table exists, so the samples are never added again, even if you delete everything.

### The query functions

Each one takes `$pdo` as its first parameter. Every query that uses user input is a **prepared statement**: the SQL has `?` placeholders and the values are sent separately, so typed text can never change the SQL (no SQL injection).

| Function | SQL |
|---|---|
| `getAll($pdo, $sort)` | `SELECT * FROM headphones ORDER BY ...` (see Sorting) |
| `getOne($pdo, $id)` | `SELECT * FROM headphones WHERE id = ?` (returns the row, or `false`) |
| `insertItem($pdo, $item)` | `INSERT INTO headphones (...) VALUES (?, ?, ?, ?, ?, ?)`, returns the new id |
| `updateItem($pdo, $id, $item)` | `UPDATE headphones SET brand = ?, ... WHERE id = ?` |
| `deleteItem($pdo, $id)` | `DELETE FROM headphones WHERE id = ?` |

The only value put straight into SQL is the `ORDER BY` in `getAll()`. That is safe because it is one of two fixed strings written in the code, never user text.

---

## 5. `index.php`, top to bottom

Knowing this order is the key to explaining the whole app.

1. **`session_start()`** so `$_SESSION` is available.
2. **`require 'db.php'`** connects and gives us `$pdo` and the functions.
3. **Sorting:** if the URL has `?sort=...`, save it in the session. Read `$sort` from the session.
4. **Forms:** if the request is `POST`, run delete, insert or update, then `redirect()` and stop.
5. **Load the list:** `$items = getAll($pdo, $sort);`
6. **Pick the current item** from `?i=`, kept inside the list.
7. **Read the message** left by the last action, then remove it from the session.
8. **Print the HTML:** toolbar, item card, navigation, delete button, insert form, footer.

### Post/Redirect/Get (the `redirect()` helper)

```php
function redirect($index, $message, $edit = false) {
    $_SESSION['message'] = $message;
    header('Location: index.php?i=' . $index . ($edit ? '&edit=1' : ''));
    exit;
}
```

After every form the code never prints a page. It saves a message in the session and sends the browser to a normal `GET` URL. This is the **Post/Redirect/Get** pattern: pressing Refresh after adding an item does **not** add it again. The message (for example `['ok', 'Added Sony WH-1000XM5.']`) is shown once on the next page and then removed with `unset`.

---

## 6. Feature by feature

### 6.1 Navigation: First, Previous, Next, Last, and "Item X of Y"

The whole list is loaded into an array `$items` (positions 0, 1, 2, ...). The current position is `$index`.

```php
$total = count($items);
$last  = max(0, $total - 1);
$index = (int) ($_GET['i'] ?? 0);
$index = max(0, min($index, $last));   // keep it between 0 and the last item
$current = $items[$index] ?? null;     // null when the collection is empty
```

- `(int)` turns any text into a number, so `?i=abc` becomes 0.
- The `max/min` line keeps the number in range. `?i=999` shows the last item, `?i=-5` shows the first.

The buttons are plain links: First is `?i=0`, Previous is `?i=<index - 1>`, Next is `?i=<index + 1>`, Last is `?i=<last>`. On the first item, First and Previous get the class `disabled` (faded and not clickable in `style.css`). Same for Next and Last on the last item.

The counter prints `Item <?= $index + 1 ?> of <?= $total ?>`. It adds 1 because arrays start at 0 but people count from 1.

**Note:** `$index` is the position in the **current sorted list**, not the database `id`.

### 6.2 Edit toggle (on/off)

There is only **one** form for the current item. It is always printed, but it changes with `$edit`:

```php
$edit = $current && isset($_GET['edit']);
```

- **Edit off** (`index.php?i=3`): the fields are inside `<fieldset disabled>`, which makes every input read-only. `style.css` styles disabled inputs to look like plain text, so it looks like a display card.
- **Edit on** (`index.php?i=3&edit=1`): no `disabled`, so the fields can be changed. PHP also prints the "Replace image" input and the Save / Cancel buttons.

The switch is a link to the **opposite** state: `index.php?i=3&edit=1` when off, `index.php?i=3` when on. Cancel is a link back without `&edit=1`.

**Saving an edit** posts `action=update`, `id` and `index`. The server checks the fields with `readForm()`, uploads a new image if one was chosen (otherwise keeps the old path), runs `updateItem()`, deletes the replaced picture from `uploads/`, and redirects to the item with Edit off.

### 6.3 Insert a new item

```html
<form method="post" action="index.php" enctype="multipart/form-data">
    <input type="hidden" name="action" value="insert">
    ...
    <input type="file" name="image" accept="image/*">
```

- `enctype="multipart/form-data"` is **required** for file uploads. Without it the file never reaches the server.
- The hidden `action` field tells `index.php` which branch to run.

Server side: `readForm()` checks the fields, `uploadImage()` saves the picture (or `DEFAULT_IMAGE` is used if none was chosen), `insertItem()` runs the `INSERT` and returns the new id. Then it finds where the new item sits in the sorted list and redirects there, so you see the item you just added and the counter shows the new total:

```php
$ids = array_column(getAll($pdo, $sort), 'id');   // e.g. [1, 2, 3, ..., 11]
redirect(array_search($id, $ids), ['ok', $message]);
```

### 6.4 Image upload on the server side (`uploadImage()` in `db.php`)

PHP puts an uploaded file in a temporary place and describes it in `$_FILES['image']` (`tmp_name`, `size`, `error`). The function:

1. **No file chosen?** Returns `null`, so the caller keeps the old image or uses `no-image.png`.
2. **Upload error or over 2 MB?** Returns `false` (shown as an error message).
3. **Real image check:** `getimagesize()` reads the inside of the file. Only JPG, PNG, GIF and WEBP pass, so renaming `virus.php` to `cat.png` does not fool it.
4. **Unique name:** `uniqid('img_')` plus an extension we choose from the detected type, for example `uploads/img_6750a1b2c3d4e.png`. Two uploads never overwrite each other.
5. **`move_uploaded_file()`** moves the temp file into `uploads/`. It only works on files that really came from an upload.
6. Returns the path, which is what gets saved in the `image` column.

`deleteImage($path)` is the reverse. It only deletes paths that start with `uploads/`, so the sample pictures in `images/` are never deleted.

### 6.5 Delete an item

The delete button is its own small form with `action=delete`, the item's `id` and the current `index`. `onsubmit="return confirm(...)"` asks "Delete this item?" first. It is a `POST`, not a link, so nothing can be deleted just by visiting a URL.

Server side: `getOne()` reads the item, `deleteItem()` removes the row, `deleteImage()` removes its uploaded picture, then it redirects to the **same index**. The next page reloads the table, so the item is gone. If it was the last one in the list, the range check in 6.1 moves you back one. If the table is empty, the page shows "The collection is empty" with only the insert form.

### 6.6 Sorting: alphabetical and default order

The two toolbar buttons are links: `index.php?sort=id` and `index.php?sort=brand`.

```php
if (isset($_GET['sort'])) {
    $_SESSION['sort'] = $_GET['sort'] === 'brand' ? 'brand' : 'id';
}
$sort = $_SESSION['sort'] ?? 'id';
```

- The choice is saved in the **session**, so it stays while you browse, edit, insert and delete. Anything other than `brand` counts as `id`.
- The sort links have no `?i=`, so you start at item 1 in the new order.

The database does the sorting in `getAll()`:

```php
$orderBy = $sort === 'brand' ? 'LOWER(brand), LOWER(model)' : 'id';
```

- **Brand A to Z:** `LOWER()` ignores upper/lower case. Items with the same brand are sorted by model.
- **Default order:** by `id`, the order items were added.

### 6.7 Load / save data across sessions

| What | Where it lives | How long |
|---|---|---|
| The headphones (all fields + image path) | The **database** | Permanently. Survives closing the browser and restarting the server. |
| Uploaded image files | The **`uploads/` folder** | Until the item is deleted or its image replaced. |
| Your sort choice | The **PHP session** (`$_SESSION`), linked to your browser by a cookie | Until the browser session ends. |
| The one-time message | The **PHP session** | Only until the next page load. |

"Save" happens every time you insert, edit or delete, because each runs an SQL statement immediately. "Load" happens at the start of every page, when `getAll()` reads the table. There is no separate Save button because nothing is kept only in the browser.

---

## 7. Checking the form on the server

The HTML form already has `required`, `min` and `maxlength`, but browser checks are easy to skip, so `readForm()` in `db.php` checks again:

- Brand and model: trimmed, not empty, at most 100 characters.
- Price: must be a number, 0 or more, rounded to 2 decimals.
- Type: must be one of `TYPES`.
- Wireless: `'1'` means Yes, anything else is No.

It returns the clean item **and** a list of error messages. If the list is not empty, `index.php` redirects back with the errors joined into one red message (and Edit on, if it was an edit).

---

## 8. Security points worth mentioning

1. **SQL injection:** every query with user data uses prepared statements (`?` placeholders).
2. **XSS (script injection):** every value from the database is printed through `h()`, which is `htmlspecialchars()`. A brand called `<script>` shows as text and never runs.
3. **Upload safety:** real image check with `getimagesize()`, 2 MB limit, file name and extension chosen by the server, `move_uploaded_file()`, and `uploads/.htaccess` turns off PHP in that folder.
4. **Database file:** `data/.htaccess` blocks downloading the SQLite file.
5. **Deletes and edits use POST**, never a plain link.
6. **Numbers from the URL or form** (`i`, `id`, `index`) are cast with `(int)`.

---

## 9. How `style.css` ties in

The PHP adds or removes CSS classes based on state, and the CSS does the visual work:

- `.btn.disabled` fades the navigation buttons at the ends of the list.
- `.btn.active` highlights the current sort.
- `.switch` / `.switch.on` draw the Edit toggle and slide its knob.
- `.card.editing` changes the card border while editing.
- `fieldset:disabled ...` rules make the form look like a display card when Edit is off.
- `.flash-ok` / `.flash-error` color the green and red messages.
- A `@media (max-width: 720px)` block rearranges the layout for phones.

---

## 10. Requirement checklist with where to find it

| Requirement | Where in the code |
|---|---|
| 2 strings, number, boolean, category, image | `createTable()` in `db.php`; `TYPES` constant |
| First / Previous / Next / Last | `<nav class="nav">` links in `index.php` |
| Current index and total | `Item <?= $index + 1 ?> of <?= $total ?>` and the range check |
| Edit with on/off toggle | `$edit` from `?edit=1`, `<fieldset disabled>`, `.switch` link, update branch |
| Insert into page and database | "Add headphones" form, insert branch, `insertItem()` |
| Delete from page and database | Delete form, `action === 'delete'` branch, `deleteItem()` |
| Sort alphabetically | `?sort=brand`, `ORDER BY LOWER(brand), LOWER(model)` in `getAll()` |
| Sort by default order | `?sort=id`, `ORDER BY id` |
| Upload images to the server | `enctype="multipart/form-data"`, `uploadImage()`, `uploads/` folder |
| Load / save across sessions | Database stores everything; `getAll()` loads it on every page |

---

## 11. A 30 second explanation for your instructor

> "Everything goes through `index.php`. Links send GET requests for navigation, the edit toggle and sorting; forms send POST requests for insert, update and delete. `index.php` loads `db.php`, which connects with PDO, creates the table the first time, and has one small function per SQL query, all using prepared statements. After every POST I redirect back with a GET, so refreshing never repeats an action. The current position is a number in the URL, kept inside the list size, and the list is reloaded from the database on every page in the sort order saved in the session. Uploaded images are checked to be real images, saved with a unique name in `uploads/`, and only their path is stored in the database. Because the data is in the database and the files are on the server, everything is still there in a new session."
