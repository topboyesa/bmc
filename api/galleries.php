<?php
/**
 * Ministries (the tabs under "Our ministries"): add, rename/describe, delete.
 */
define('APP_DEPTH', 1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/images.php';
api_bootstrap();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_fail('Unknown request.', 405);
}
$action = (string) ($_GET['action'] ?? '');

function unique_slug(string $title): string
{
    $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $title), '-'));
    $slug = $slug !== '' ? substr($slug, 0, 40) : 'ministry';
    $candidate = $slug;
    $n = 2;
    while (db_val('SELECT COUNT(*) FROM galleries WHERE slug = ?', [$candidate]) > 0) {
        $candidate = $slug . '-' . $n++;
    }
    return $candidate;
}

function ministry_or_fail(int $id): array
{
    $g = db_one("SELECT * FROM galleries WHERE id = ? AND kind = 'ministry'", [$id]);
    if (!$g) {
        json_fail('That ministry no longer exists. Refresh the page.', 404);
    }
    return $g;
}

switch ($action) {
    case 'create':
        $admin = require_admin_api('media');
        $title = input_str('title', 60);
        $blurb = input_str('blurb', 400);
        if ($title === '') {
            json_fail('Give the ministry a name.', 422);
        }
        $order = (int) db_val("SELECT COALESCE(MAX(sort_order), 0) + 1 FROM galleries WHERE kind = 'ministry'");
        db_exec("INSERT INTO galleries (slug, kind, title, blurb, sort_order) VALUES (?, 'ministry', ?, ?, ?)",
            [unique_slug($title), $title, $blurb !== '' ? $blurb : null, $order]);
        $id = (int) db()->lastInsertId();
        log_activity($admin, 'ministry_added', $title);
        json_out(['ok' => true, 'id' => $id, 'slug' => db_val('SELECT slug FROM galleries WHERE id = ?', [$id])]);

    case 'update':
        $admin = require_admin_api('media');
        $g = ministry_or_fail(input_int('id'));
        $title = input_str('title', 60);
        $blurb = input_str('blurb', 400);
        if ($title === '') {
            json_fail('Give the ministry a name.', 422);
        }
        db_exec('UPDATE galleries SET title = ?, blurb = ? WHERE id = ?', [$title, $blurb !== '' ? $blurb : null, (int) $g['id']]);
        log_activity($admin, 'ministry_updated', $title);
        json_out(['ok' => true]);

    case 'move':
        $admin = require_admin_api('media');
        $g = ministry_or_fail(input_int('id'));
        $dir = input_str('dir', 5) === 'left' ? -1 : 1;
        $list = db_all("SELECT id FROM galleries WHERE kind = 'ministry' ORDER BY sort_order, id");
        $ids = array_map(fn ($r) => (int) $r['id'], $list);
        $pos = array_search((int) $g['id'], $ids, true);
        $swap = $pos + $dir;
        if ($pos !== false && $swap >= 0 && $swap < count($ids)) {
            [$ids[$pos], $ids[$swap]] = [$ids[$swap], $ids[$pos]];
            foreach ($ids as $i => $id) {
                db_exec('UPDATE galleries SET sort_order = ? WHERE id = ?', [$i + 1, $id]);
            }
        }
        json_out(['ok' => true]);

    case 'delete':
        // Deleting a whole ministry (and its photos) is kept for the super admin.
        $admin = require_admin_api('users');
        $g = ministry_or_fail(input_int('id'));
        $images = db_all('SELECT * FROM images WHERE gallery_id = ?', [(int) $g['id']]);
        db_exec('DELETE FROM galleries WHERE id = ?', [(int) $g['id']]); // photos go with it (ON DELETE CASCADE)
        foreach ($images as $img) {
            delete_image_files_if_unused($img['file_base'], $img['ext'], $img['widths']);
        }
        log_activity($admin, 'ministry_deleted', $g['title'] . ' (' . count($images) . ' photos)');
        json_out(['ok' => true]);

    default:
        json_fail('Unknown request.', 400);
}
