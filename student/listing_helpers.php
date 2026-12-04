<?php
/** Shared helpers for Member 2: Product Listings and Seller Management. */
require_once __DIR__ . '/../includes/listing_rules.php';

const LISTING_CATEGORIES = ['Book', 'Electronics', 'Clothing', 'Furniture', 'Others'];

const LISTING_CONDITIONS = ['NEW', 'LIKE_NEW', 'GOOD', 'FAIR'];
const LISTING_MAX_PHOTO_BYTES = 5 * 1024 * 1024; // 5 MB

function listing_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function listing_current_user_id(): int
{
    return (int)($_SESSION['user_id'] ?? 0);
}

function listing_csrf_token(): string
{
    if (empty($_SESSION['listing_csrf_token'])) {
        $_SESSION['listing_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['listing_csrf_token'];
}

function listing_verify_csrf(): void
{
    $submitted = (string)($_POST['csrf_token'] ?? '');
    $known = (string)($_SESSION['listing_csrf_token'] ?? '');

    if ($known === '' || $submitted === '' || !hash_equals($known, $submitted)) {
        http_response_code(419);
        exit('Your form session has expired. Go back, refresh the page and try again.');
    }
}

function listing_set_flash(string $type, string $message): void
{
    $_SESSION['listing_flash'] = ['type' => $type, 'message' => $message];
}

function listing_get_flash(): ?array
{
    if (empty($_SESSION['listing_flash'])) {
        return null;
    }
    $flash = $_SESSION['listing_flash'];
    unset($_SESSION['listing_flash']);
    return $flash;
}

function listing_store_old_input(array $input): void
{
    $allowed = ['title', 'description', 'category', 'price', 'shipping_fee', 'delivery_options', 'item_condition'];
    $old = [];
    foreach ($allowed as $key) {
        $old[$key] = is_scalar($input[$key] ?? null) ? (string)$input[$key] : '';
    }
    $_SESSION['listing_old_input'] = $old;
}

function listing_take_old_input(): array
{
    $old = $_SESSION['listing_old_input'] ?? [];
    unset($_SESSION['listing_old_input']);
    return is_array($old) ? $old : [];
}

function listing_redirect(string $target): never
{
    header('Location: ' . $target);
    exit;
}

/** Validate listing fields on the server before an INSERT or UPDATE. */
function listing_validate_form(array $input): array
{
    $values = [
        'title' => trim((string)($input['title'] ?? '')),
        'description' => trim((string)($input['description'] ?? '')),
        'category' => trim((string)($input['category'] ?? '')),
        'price' => trim((string)($input['price'] ?? '')),
        'shipping_fee' => trim(is_string($input['shipping_fee'] ?? '') ? ($input['shipping_fee'] ?? '') : ''),
        'delivery_options' => is_string($input['delivery_options'] ?? null) ? $input['delivery_options'] : '',
        'item_condition' => trim((string)($input['item_condition'] ?? '')),
    ];
    $errors = [];

    $titleLength = function_exists('mb_strlen') ? mb_strlen($values['title'], 'UTF-8') : strlen($values['title']);
    if ($values['title'] === '') {
        $errors[] = 'Please enter an item title.';
    } elseif ($titleLength > 150) {
        $errors[] = 'The item title must not exceed 150 characters.';
    }

    if ($values['description'] === '') {
        $errors[] = 'Please enter an item description.';
    } elseif (strlen($values['description']) > 60000) {
        $errors[] = 'The item description is too long.';
    }

    if (!in_array($values['category'], LISTING_CATEGORIES, true)) {
        $errors[] = 'Please choose a valid item category.';
    }

    // DECIMAL(10,2): maximum eight digits before the decimal point and two after.
    $moneyPattern = '/\A\d{1,8}(?:\.\d{1,2})?\z/';
    if (!preg_match($moneyPattern, $values['price']) || (float)$values['price'] <= 0) {
        $errors[] = 'Price must be a valid amount greater than RM0.00.';
    } else {
        $values['price'] = number_format((float)$values['price'], 2, '.', '');
    }

    if (!isset(LISTING_DELIVERY_OPTIONS[$values['delivery_options']])) {
        $errors[] = 'Please choose valid delivery options.';
    }

    if ($values['delivery_options'] === 'MEETUP') {
        $values['shipping_fee'] = '0.00';
    } elseif (!preg_match($moneyPattern, $values['shipping_fee']) || (float)$values['shipping_fee'] < 0) {
        $errors[] = 'Shipping fee must be RM0.00 or a positive amount.';
    } else {
        $values['shipping_fee'] = number_format((float)$values['shipping_fee'], 2, '.', '');
    }

    if (!in_array($values['item_condition'], LISTING_CONDITIONS, true)) {
        $errors[] = 'Please choose a valid item condition.';
    }

    return [$values, $errors];
}

/**
 * Save an uploaded image. Returns a relative path such as uploads/listings/<random>.jpg.
 * Returns null if no new file was selected and the upload is optional.
 */
/** Validate and move an image; MySQL stores only the returned relative path. */
function listing_store_photo(array $file, bool $required): ?string
{
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;

    if ($error === UPLOAD_ERR_NO_FILE) {
        if ($required) {
            throw new RuntimeException('Please upload an item photo.');
        }
        return null;
    }

    if ($error !== UPLOAD_ERR_OK) {
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new RuntimeException('The photo is too large. Please upload an image under 5 MB.');
        }
        throw new RuntimeException('The photo could not be uploaded. Please try again.');
    }

    $tmp = (string)($file['tmp_name'] ?? '');
    $size = (int)($file['size'] ?? 0);
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new RuntimeException('The uploaded photo is invalid.');
    }
    if ($size < 1 || $size > LISTING_MAX_PHOTO_BYTES) {
        throw new RuntimeException('Please upload an image no larger than 5 MB.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmp);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Photo must be a JPG, PNG or WEBP image.');
    }

    $imageInfo = @getimagesize($tmp);
    if ($imageInfo === false || ($imageInfo['mime'] ?? '') !== $mime) {
        throw new RuntimeException('The uploaded file is not a valid image.');
    }

    $root = dirname(__DIR__);
    $directory = $root . '/uploads/listings';
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('The photo upload folder could not be created.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
    $destination = $directory . '/' . $filename;
    if (!move_uploaded_file($tmp, $destination)) {
        throw new RuntimeException('The photo could not be saved. Check the uploads/listings folder permissions.');
    }

    return 'uploads/listings/' . $filename;
}

function listing_photo_url(?string $relativePath): string
{
    return app_photo_url($relativePath);
}

function listing_remove_photo(?string $relativePath): void
{
    $relativePath = (string)$relativePath;
    if (!str_starts_with($relativePath, 'uploads/listings/')) {
        return;
    }

    $filename = basename($relativePath);
    if ($filename === '' || $filename === '.' || $filename === '/') {
        return;
    }

    $path = dirname(__DIR__) . '/uploads/listings/' . $filename;
    if (is_file($path)) {
        @unlink($path);
    }
}

/** Read order history to decide edit, permanent-delete and withdrawal eligibility. */
function listing_order_stats(PDO $pdo, int $listingId, bool $lockRows = false): array
{
    $sql = 'SELECT order_status FROM orders WHERE listing_id = ?';
    if ($lockRows) {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$listingId]);
    $statuses = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $total = count($statuses);
    $activeWithdrawal = 0;
    $nonCancelled = 0;
    foreach ($statuses as $status) {
        $status = strtoupper((string)$status);
        if ($status === 'PENDING' || $status === 'SHIPPED') {
            $activeWithdrawal++;
        }
        if ($status !== 'CANCELLED') {
            $nonCancelled++;
        }
    }

    return [
        'total_orders' => $total,
        'active_withdrawal_orders' => $activeWithdrawal,
        'non_cancelled_orders' => $nonCancelled,
    ];
}

/** Retrieve a listing only when its ID and authenticated seller ID both match. */
function listing_get_owned(PDO $pdo, int $listingId, int $sellerId, bool $lock = false): ?array
{
    $sql = 'SELECT * FROM listings WHERE listing_id = ? AND seller_id = ?';
    if ($lock) {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$listingId, $sellerId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function listing_page_start(string $title): void
{
    $flash = listing_get_flash();
    ?>
    <!doctype html>
    <html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?= listing_e($title) ?> | UniTrade</title>
        <link rel="stylesheet" href="../assets/listings.css">
        <link rel="stylesheet" href="../css/navigation.css">
    </head>
    <body>
    <?php require __DIR__ . '/../includes/nav.php'; ?>
    <main class="page-shell">
        <div class="page-heading">
            <div>
                <p class="eyebrow">STUDENT MARKETPLACE</p>
                <h1><?= listing_e($title) ?></h1>
            </div>
        </div>
        <?php if ($flash): ?>
            <div class="alert <?= listing_e($flash['type']) ?>" role="status"><?= listing_e($flash['message']) ?></div>
        <?php endif; ?>
    <?php
}

function listing_page_end(): void
{
    ?>
    </main>
    <footer class="site-footer">UniTrade · UNIMAS Student Marketplace</footer>
    </body>
    </html>
    <?php
}

function listing_form_errors(array $errors): void
{
    if (!$errors) {
        return;
    }
    ?>
    <div class="alert error" role="alert">
        <strong>Please correct the following:</strong>
        <ul>
            <?php foreach ($errors as $error): ?>
                <li><?= listing_e($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php
}

function listing_render_form(array $values, bool $isEdit, ?string $photoPath = null, ?int $listingId = null): void
{
    $action = $isEdit ? 'update_listing_action.php' : 'add_listing_action.php';
    $selectedDelivery = $values['delivery_options'] ?? '';
    $showShippingFee = in_array($selectedDelivery, ['SHIPPING', 'BOTH'], true);
    ?>
    <form class="listing-form" action="<?= listing_e($action) ?>" method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= listing_e(listing_csrf_token()) ?>">
        <?php if ($isEdit && $listingId !== null): ?>
            <input type="hidden" name="listing_id" value="<?= (int)$listingId ?>">
        <?php endif; ?>

        <div class="form-grid">
            <label class="field field-full">
                <span>Item title <b>*</b></span>
                <input type="text" name="title" maxlength="150" required value="<?= listing_e($values['title'] ?? '') ?>" placeholder="e.g. Introduction to Psychology textbook">
            </label>

            <label class="field">
                <span>Category <b>*</b></span>
                <select name="category" required>
                    <option value="">Choose a category</option>
                    <?php foreach (LISTING_CATEGORIES as $category): ?>
                        <option value="<?= listing_e($category) ?>" <?= (($values['category'] ?? '') === $category) ? 'selected' : '' ?>><?= listing_e($category) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>

            <label class="field">
                <span>Item condition <b>*</b></span>
                <select name="item_condition" required>
                    <option value="">Choose condition</option>
                    <?php foreach (LISTING_CONDITIONS as $condition): ?>
                        <option value="<?= listing_e($condition) ?>" <?= (($values['item_condition'] ?? '') === $condition) ? 'selected' : '' ?>><?= listing_e(CONDITION_LABELS[$condition] ?? $condition) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>

            <label class="field">
                <span>Price (RM) <b>*</b></span>
                <input type="number" name="price" min="0.01" max="99999999.99" step="0.01" required value="<?= listing_e($values['price'] ?? '') ?>" placeholder="45.00">
            </label>

            <label class="field">
                <span>Delivery options <b>*</b></span>
                <select name="delivery_options" id="listing-delivery-options" required>
                    <option value="">Choose delivery options</option>
                    <?php foreach (LISTING_DELIVERY_OPTIONS as $option => $label): ?>
                        <option value="<?= listing_e($option) ?>" <?= $selectedDelivery === $option ? 'selected' : '' ?>><?= listing_e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>

            <div id="listing-shipping-fee" <?= $showShippingFee ? '' : 'hidden' ?>>
                <label class="field">
                    <span>Shipping fee (RM) <b>*</b></span>
                <input type="number" name="shipping_fee" min="0" max="99999999.99" step="0.01" <?= $showShippingFee ? 'required' : 'disabled' ?> value="<?= listing_e($values['shipping_fee'] ?? '0.00') ?>" placeholder="0.00">
                    <small>Enter the fixed fee for shipping. RM 0.00 means free shipping.</small>
                </label>
            </div>

            <label class="field field-full">
                <span>Description <b>*</b></span>
                <textarea name="description" rows="5" required placeholder="Describe the item's condition, features and anything buyers should know."><?= listing_e($values['description'] ?? '') ?></textarea>
            </label>

            <?php if ($isEdit && $photoPath): ?>
                <div class="field field-full current-photo">
                    <span>Current photo</span>
                    <img src="<?= listing_e(listing_photo_url($photoPath)) ?>" alt="Current listing photo">
                    <small>Choose a new photo only if you want to replace this one.</small>
                </div>
            <?php endif; ?>

            <label class="field field-full">
                <span><?= $isEdit ? 'Replace item photo (optional)' : 'Item photo *' ?></span>
                <input type="file" name="photo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" <?= $isEdit ? '' : 'required' ?>>
                <small>Accepted formats: JPG, PNG or WEBP. Maximum size: 5 MB.</small>
            </label>
        </div>

        <div class="form-note">
            <strong>Administrator review:</strong> <?= $isEdit ? 'After you save your changes, this listing will return to PENDING for a new review.' : 'New listings are saved as PENDING and will appear in the catalogue only after approval.' ?>
        </div>
        <div class="form-actions">
            <a class="button button-light" href="my_listings.php">Cancel</a>
            <button class="button button-primary" type="submit"><?= $isEdit ? 'Save Changes' : 'Submit Listing' ?></button>
        </div>
    </form>
    <script>
    (() => {
        const options = document.getElementById('listing-delivery-options');
        const feeContainer = document.getElementById('listing-shipping-fee');
        const fee = feeContainer.querySelector('input');
        function updateShippingFee() {
            const offersShipping = options.value === 'BOTH' || options.value === 'SHIPPING';
            feeContainer.hidden = !offersShipping;
            fee.disabled = !offersShipping;
            fee.required = offersShipping;
        }
        options.addEventListener('change', updateShippingFee);
        updateShippingFee();
    })();
    </script>
    <?php
}
