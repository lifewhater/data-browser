<?php
/*
 * index.php
 * Headphone Finder: a data browser for a collection of headphones.
 * Part 1 (PHP) handles sorting and the forms (insert, update, delete).
 * Part 2 (HTML) shows the current item, the buttons and the insert form.
 */
session_start();
require 'db.php';      // gives us $pdo and the database functions

// Go to an item (by its position in the list), show a message, and stop.
// After every form we redirect like this, so pressing Refresh never repeats the action.
function redirect($index, $message, $edit = false)
{
    $_SESSION['message'] = $message;
    header('Location: index.php?i=' . $index . ($edit ? '&edit=1' : ''));
    exit;
}

/* ---------- Sorting ---------- */
// The choice is kept in the session, so it stays while you browse.
if (isset($_GET['sort'])) {
    $_SESSION['sort'] = $_GET['sort'] === 'brand' ? 'brand' : 'id';
}
$sort = $_SESSION['sort'] ?? 'id';

/* ---------- Forms: insert, update, delete ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $index  = (int) ($_POST['index'] ?? 0);
    $id     = (int) ($_POST['id'] ?? 0);

    if ($action === 'delete') {
        $old = getOne($pdo, $id);
        if ($old) {
            deleteItem($pdo, $id);
            deleteImage($old['image']);     // remove its uploaded picture too
        }
        redirect($index, ['ok', 'Item deleted.']);
    }

    // Insert and update both use the same 5 fields and the image.
    [$item, $errors] = readForm($_POST);
    $image = uploadImage();
    if ($image === false) {
        $errors[] = 'The image must be a JPG, PNG, GIF or WEBP file of 2 MB or less.';
    }
    if ($errors) {
        redirect($index, ['error', implode(' ', $errors)], $action === 'update');
    }

    if ($action === 'insert') {
        $item['image'] = $image ?? DEFAULT_IMAGE;
        $id = insertItem($pdo, $item);
        $message = 'Added ' . $item['brand'] . ' ' . $item['model'] . '.';
    } else {
        $old = getOne($pdo, $id);
        if (!$old) {
            redirect($index, ['error', 'That item no longer exists.']);
        }
        $item['image'] = $image ?? $old['image'];   // keep the old image if no new one
        updateItem($pdo, $id, $item);
        if ($image) {
            deleteImage($old['image']);             // the old picture is replaced
        }
        $message = 'Changes saved.';
    }

    // Show the item we just added or edited: find its position in the sorted list.
    $ids = array_column(getAll($pdo, $sort), 'id');
    redirect(array_search($id, $ids), ['ok', $message]);
}

/* ---------- Load the collection and pick the current item ---------- */
$items = getAll($pdo, $sort);
$total = count($items);
$last  = max(0, $total - 1);

$index = (int) ($_GET['i'] ?? 0);
$index = max(0, min($index, $last));      // keep it between 0 and the last item

$current = $items[$index] ?? null;        // null when the collection is empty
$edit    = $current && isset($_GET['edit']);
$grid    = ($_GET['view'] ?? '') === 'grid';   // show all items at once

// A message from the last action is shown once, then removed.
$message = $_SESSION['message'] ?? null;
unset($_SESSION['message']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Headphone Finder</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<header class="top">
    <div class="wrap">
        <h1>Headphones</h1>
        <p>My current interest in headphones</p>
    </div>
</header>

<main class="wrap">

    <?php if ($message): ?>
        <p class="flash flash-<?= $message[0] ?>"><?= h($message[1]) ?></p>
    <?php endif; ?>

    <!-- Toolbar: view, sorting and the edit toggle -->
    <div class="toolbar">
        <div class="group">
            <span class="label">View</span>
            <a class="btn small <?= $grid ? '' : 'active' ?>" href="index.php?i=<?= $index ?>">One item</a>
            <a class="btn small <?= $grid ? 'active' : '' ?>" href="index.php?view=grid">Grid</a>

            <span class="label sep">Sort</span>
            <!-- In grid mode the sort links keep &view=grid, so you stay in the grid -->
            <a class="btn small <?= $sort === 'id' ? 'active' : '' ?>" href="index.php?sort=id<?= $grid ? '&view=grid' : '' ?>">Default order</a>
            <a class="btn small <?= $sort === 'brand' ? 'active' : '' ?>" href="index.php?sort=brand<?= $grid ? '&view=grid' : '' ?>">Brand A to Z</a>
        </div>

        <?php if ($current && !$grid): ?>
            <!-- The switch links to the opposite state: edit on <-> edit off -->
            <a class="switch <?= $edit ? 'on' : '' ?>" href="index.php?i=<?= $index ?><?= $edit ? '' : '&edit=1' ?>">
                <span class="track"><span class="knob"></span></span>
                Edit <?= $edit ? 'on' : 'off' ?>
            </a>
        <?php endif; ?>
    </div>

    <?php if ($current && $grid): ?>
        <!-- Grid view: one small card per item, in the current sort order.
             $i is the position in the list, so clicking a card opens that item. -->
        <section class="items-grid">
            <?php foreach ($items as $i => $item): ?>
                <a class="tile" href="index.php?i=<?= $i ?>">
                    <div class="tile-photo">
                        <img src="<?= h($item['image']) ?>" alt="<?= h($item['brand'] . ' ' . $item['model']) ?>">
                    </div>
                    <div class="tile-body">
                        <span class="tile-brand"><?= h($item['brand']) ?></span>
                        <strong class="tile-model"><?= h($item['model']) ?></strong>
                        <span class="tile-price">$<?= number_format($item['price'], 2) ?></span>
                        <span class="tile-tags">
                            <span class="tag"><?= h($item['type']) ?></span>
                            <span class="tag"><?= $item['wireless'] == 1 ? 'Wireless' : 'Wired' ?></span>
                        </span>
                    </div>
                </a>
            <?php endforeach; ?>
        </section>
    <?php elseif ($current): ?>
        <!-- The current item. With edit off, the fieldset is disabled so it is read-only. -->
        <section class="card <?= $edit ? 'editing' : '' ?>">
            <div class="photo">
                <img src="<?= h($current['image']) ?>" alt="<?= h($current['brand'] . ' ' . $current['model']) ?>">
            </div>

            <form class="details" method="post" action="index.php" enctype="multipart/form-data">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" value="<?= $current['id'] ?>">
                <input type="hidden" name="index" value="<?= $index ?>">

                <fieldset <?= $edit ? '' : 'disabled' ?>>
                    <label>Brand
                        <input type="text" name="brand" maxlength="100" required value="<?= h($current['brand']) ?>">
                    </label>
                    <label>Model
                        <input type="text" name="model" maxlength="100" required value="<?= h($current['model']) ?>">
                    </label>
                    <label>Price (USD)
                        <input type="number" name="price" min="0" step="0.01" required
                               value="<?= number_format($current['price'], 2, '.', '') ?>">
                    </label>
                    <label>Type
                        <select name="type">
                            <?php foreach (TYPES as $type): ?>
                                <option <?= $current['type'] === $type ? 'selected' : '' ?>><?= $type ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <div class="radio-row">
                        <span>Wireless</span>
                        <label><input type="radio" name="wireless" value="1" <?= $current['wireless'] == 1 ? 'checked' : '' ?>> Yes</label>
                        <label><input type="radio" name="wireless" value="0" <?= $current['wireless'] == 0 ? 'checked' : '' ?>> No</label>
                    </div>

                    <?php if ($edit): ?>
                        <label>Replace image (optional)
                            <input type="file" name="image" accept="image/*">
                        </label>
                        <div class="actions">
                            <button class="btn primary" type="submit">Save changes</button>
                            <a class="btn" href="index.php?i=<?= $index ?>">Cancel</a>
                        </div>
                    <?php endif; ?>
                </fieldset>
            </form>
        </section>

        <!-- Navigation. On the first or last item, the buttons that can't be used are faded out. -->
        <nav class="nav">
            <a class="btn <?= $index === 0 ? 'disabled' : '' ?>" href="index.php?i=0">&laquo; First</a>
            <a class="btn <?= $index === 0 ? 'disabled' : '' ?>" href="index.php?i=<?= $index - 1 ?>">&lsaquo; Previous</a>
            <span class="counter">Item <strong><?= $index + 1 ?></strong> of <strong><?= $total ?></strong></span>
            <a class="btn <?= $index === $last ? 'disabled' : '' ?>" href="index.php?i=<?= $index + 1 ?>">Next &rsaquo;</a>
            <a class="btn <?= $index === $last ? 'disabled' : '' ?>" href="index.php?i=<?= $last ?>">Last &raquo;</a>
        </nav>

        <form class="delete" method="post" action="index.php" onsubmit="return confirm('Delete this item?');">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= $current['id'] ?>">
            <input type="hidden" name="index" value="<?= $index ?>">
            <button class="btn danger" type="submit">Delete this item</button>
        </form>
    <?php else: ?>
        <section class="empty">
            <h2>The collection is empty</h2>
            <p>Add your first pair of headphones with the form below.</p>
        </section>
    <?php endif; ?>

    <!-- Insert a new item -->
    <section class="insert">
        <h2>Add headphones</h2>
        <form method="post" action="index.php" enctype="multipart/form-data">
            <input type="hidden" name="action" value="insert">
            <input type="hidden" name="index" value="<?= $index ?>">
            <div class="grid">
                <label>Brand
                    <input type="text" name="brand" maxlength="100" required placeholder="e.g. Sony">
                </label>
                <label>Model
                    <input type="text" name="model" maxlength="100" required placeholder="e.g. WH-1000XM5">
                </label>
                <label>Price (USD)
                    <input type="number" name="price" min="0" step="0.01" required placeholder="199.99">
                </label>
                <label>Type
                    <select name="type">
                        <?php foreach (TYPES as $type): ?>
                            <option><?= $type ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <div class="radio-row">
                    <span>Wireless</span>
                    <label><input type="radio" name="wireless" value="1" checked> Yes</label>
                    <label><input type="radio" name="wireless" value="0"> No</label>
                </div>
                <label>Image (JPG, PNG, GIF or WEBP, up to 2 MB)
                    <input type="file" name="image" accept="image/*">
                </label>
            </div>
            <button class="btn primary" type="submit">Add to collection</button>
        </form>
    </section>

</main>

<footer class="wrap foot">
    <?= $total ?> item<?= $total === 1 ? '' : 's' ?> saved in the database
</footer>

</body>
</html>
