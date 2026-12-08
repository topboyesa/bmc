<?php
/**
 * Photos in any gallery: upload, list, describe, reorder, delete.
 */
define('APP_DEPTH', 1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/render.php';
api_bootstrap();

$admin = require_admin_api();
$action = (string) ($_GET['action'] ?? '');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

/** Loads a gallery and checks the admin may edit it (project photos need the projects permission). */
function editable_gallery(array $admin, int $galleryId): array
{
    $gallery = db_one('SELECT * FROM galleries WHERE id = ?', [$galleryId]);
    if (!$gallery) {
        json_fail('That photo area no longer exists. Refresh the page.', 404);
    }
    $perm = $gallery['kind'] === 'project' ? 'projects' : 'media';
    if (!admin_can($admin, $perm)) {
        json_fail("Your account doesn't have permission to change these photos.", 403);
    }
    return $gallery;
}

function image_with_gallery(array $admin, int $imageId): array
{
    $img = db_one('SELECT * FROM images WHERE id = ?', [$imageId]);
    if (!$img) {
        json_fail('That photo was already removed. Refresh the page.', 404);
    }
    editable_gallery($admin, (int) $img['gallery_id']);
    return $img;
}

function slide_sizes(string $kind): string
{
    switch ($kind) {
        case 'hero':
            return SIZES_HERO;
        case 'poster':
            return SIZES_POSTER;
        case 'project':
            return SIZES_CARD;
        default:
            return SIZES_CAROUSEL;
    }
}

if ($action === 'list' && $method === 'GET') {
    $gallery = editable_gallery($admin, input_int('gallery_id', $_GET));
    $images = db_all('SELECT * FROM images WHERE gallery_id = ? ORDER BY sort_order, id', [(int) $gallery['id']]);
    json_out(['ok' => true, 'gallery' => ['id' => (int) $gallery['id'], 'title' => $gallery['title'], 'kind' => $gallery['kind']],
              'images' => array_map('image_payload', $images)]);
}

if ($method !== 'POST') {
    json_fail('Unknown request.', 405);
}

switch ($action) {
    case 'upload':
        $gallery = editable_gallery($admin, input_int('gallery_id', $_POST));
        $alt = input_str('alt', 255, $_POST);
        try {
            $info = process_uploaded_photo($_FILES['photo'] ?? []);
        } catch (RuntimeException $ex) {
            json_fail($ex->getMessage(), 422);
        }
        $nextOrder = (int) db_val('SELECT COALESCE(MAX(sort_order), -1) + 1 FROM images WHERE gallery_id = ?', [(int) $gallery['id']]);
        db_exec('INSERT INTO images (gallery_id, file_base, ext, widths, width, height, color, alt, sort_order, uploaded_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [(int) $gallery['id'], $info['file_base'], $info['ext'], $info['widths'], $info['width'], $info['height'], $info['color'], $alt, $nextOrder, $admin['id']]);
        $img = db_one('SELECT * FROM images WHERE id = ?', [(int) db()->lastInsertId()]);

        // The M-Pesa poster shows one photo: a new upload replaces the old one.
        if ($gallery['kind'] === 'poster') {
            foreach (db_all('SELECT * FROM images WHERE gallery_id = ? AND id <> ?', [(int) $gallery['id'], (int) $img['id']]) as $old) {
                db_exec('DELETE FROM images WHERE id = ?', [(int) $old['id']]);
                delete_image_files_if_unused($old['file_base'], $old['ext'], $old['widths']);
            }
        }
        log_activity($admin, 'photo_added', $gallery['title']);
        $payload = image_payload($img);
        $payload['slide'] = render_slides([$img], slide_sizes($gallery['kind']), false, $gallery['kind'] === 'hero');
        $payload['img'] = render_img($img, slide_sizes($gallery['kind']));
        json_out(['ok' => true, 'image' => $payload,
                  'count' => (int) db_val('SELECT COUNT(*) FROM images WHERE gallery_id = ?', [(int) $gallery['id']])]);

    case 'update':
        $img = image_with_gallery($admin, input_int('id'));
        db_exec('UPDATE images SET alt = ? WHERE id = ?', [input_str('alt', 255), (int) $img['id']]);
        json_out(['ok' => true]);

    case 'delete':
        $img = image_with_gallery($admin, input_int('id'));
        $gallery = db_one('SELECT * FROM galleries WHERE id = ?', [(int) $img['gallery_id']]);
        db_exec('DELETE FROM images WHERE id = ?', [(int) $img['id']]);
        delete_image_files_if_unused($img['file_base'], $img['ext'], $img['widths']);
        log_activity($admin, 'photo_deleted', $gallery['title'] ?? '');
        json_out(['ok' => true, 'count' => (int) db_val('SELECT COUNT(*) FROM images WHERE gallery_id = ?', [(int) $img['gallery_id']])]);

    case 'reorder':
        $gallery = editable_gallery($admin, input_int('gallery_id'));
        $raw = request_data()['ids'] ?? [];
        $ids = array_values(array_filter(array_map('intval', is_array($raw) ? $raw : explode(',', (string) $raw))));
        $valid = array_map('intval', array_column(db_all('SELECT id FROM images WHERE gallery_id = ?', [(int) $gallery['id']]), 'id'));
        $pdo = db();
        $pdo->beginTransaction();
        $order = 0;
        foreach ($ids as $id) {
            if (in_array($id, $valid, true)) {
                db_exec('UPDATE images SET sort_order = ? WHERE id = ?', [$order++, $id]);
            }
        }
        $pdo->commit();
        log_activity($admin, 'photos_reordered', $gallery['title']);
        json_out(['ok' => true]);

    default:
        json_fail('Unknown request.', 400);
}
