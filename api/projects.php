<?php
/**
 * Church projects and the giving recorded against them.
 */
define('APP_DEPTH', 1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/content.php';
api_bootstrap();

$action = (string) ($_GET['action'] ?? '');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

function project_or_fail(int $id): array
{
    $p = db_one('SELECT * FROM projects WHERE id = ?', [$id]);
    if (!$p) {
        json_fail('That project no longer exists. Refresh the page.', 404);
    }
    return $p;
}

/** Validates the project form. Returns [fields, error]. */
function project_fields(): array
{
    $f = [
        'title'       => input_str('title', 150),
        'summary'     => input_str('summary', 1200),
        'goal'        => input_money('goal'),
        'status'      => input_str('status', 12),
        'start_date'  => input_date('start_date'),
        'target_date' => input_date('target_date'),
    ];
    if ($f['title'] === '') {
        return [$f, 'Give the project a name.'];
    }
    if ($f['goal'] === null || $f['goal'] <= 0) {
        return [$f, 'Enter the amount the project needs, in shillings.'];
    }
    if ($f['goal'] > 9999999999) {
        return [$f, 'That goal is too large.'];
    }
    if (!array_key_exists($f['status'], PROJECT_STATUS_LABELS)) {
        $f['status'] = 'ongoing';
    }
    if ($f['start_date'] && $f['target_date'] && $f['target_date'] < $f['start_date']) {
        return [$f, 'The target date is before the start date.'];
    }
    return [$f, null];
}

if ($method === 'GET' && $action === 'contributions') {
    require_admin_api('finance');
    $p = project_or_fail(input_int('project_id', $_GET));
    $rows = db_all('SELECT c.id, c.amount, c.source, c.note, c.received_on, c.mpesa_txn_id, a.name AS recorded_by_name
                    FROM contributions c LEFT JOIN admins a ON a.id = c.recorded_by
                    WHERE c.project_id = ? ORDER BY c.received_on DESC, c.id DESC LIMIT 200', [(int) $p['id']]);
    $total = (float) db_val('SELECT COALESCE(SUM(amount), 0) FROM contributions WHERE project_id = ?', [(int) $p['id']]);
    json_out(['ok' => true, 'project' => ['id' => (int) $p['id'], 'title' => $p['title']], 'total' => $total, 'rows' => array_map(function ($r) {
        return [
            'id'       => (int) $r['id'],
            'amount'   => (float) $r['amount'],
            'amount_label' => kes($r['amount']),
            'source'   => $r['source'],
            'note'     => (string) $r['note'],
            'date'     => $r['received_on'],
            'date_label' => nice_date($r['received_on']),
            'by'       => (string) ($r['recorded_by_name'] ?? ($r['mpesa_txn_id'] ? 'M-Pesa (automatic)' : '')),
        ];
    }, $rows)]);
}

if ($method !== 'POST') {
    json_fail('Unknown request.', 405);
}

switch ($action) {
    case 'create':
        $admin = require_admin_api('projects');
        [$f, $err] = project_fields();
        if ($err) {
            json_fail($err, 422);
        }
        $pdo = db();
        $pdo->beginTransaction();
        db_exec("INSERT INTO galleries (slug, kind, title) VALUES (?, 'project', ?)", ['project-' . random_hex(5), $f['title']]);
        $galleryId = (int) $pdo->lastInsertId();
        $slot = $f['status'] === 'hidden' ? null : free_color_slot();
        $order = (int) db_val('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM projects');
        db_exec('INSERT INTO projects (gallery_id, title, summary, goal_amount, status, color_slot, start_date, target_date, sort_order, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$galleryId, $f['title'], $f['summary'] ?: null, $f['goal'], $f['status'], $slot, $f['start_date'], $f['target_date'], $order, $admin['id']]);
        $projectId = (int) $pdo->lastInsertId();

        // Money already collected before the project went on the website (treasurer / pastor only).
        $opening = input_money('raised_so_far');
        if ($opening && $opening > 0 && admin_can($admin, 'finance')) {
            db_exec("INSERT INTO contributions (project_id, amount, source, note, received_on, recorded_by) VALUES (?, ?, 'opening', 'Raised before the project was added to the website', ?, ?)",
                [$projectId, $opening, $f['start_date'] ?: date('Y-m-d'), $admin['id']]);
        }
        $pdo->commit();
        log_activity($admin, 'project_added', $f['title'] . ' (goal ' . kes($f['goal']) . ')');
        json_out(['ok' => true, 'id' => $projectId, 'gallery_id' => $galleryId]);

    case 'update':
        $admin = require_admin_api('projects');
        $p = project_or_fail(input_int('id'));
        [$f, $err] = project_fields();
        if ($err) {
            json_fail($err, 422);
        }
        $slot = $p['color_slot'] !== null ? (int) $p['color_slot'] : null;
        if ($f['status'] !== 'hidden') {
            $taken = $slot !== null && (int) db_val("SELECT COUNT(*) FROM projects WHERE color_slot = ? AND status <> 'hidden' AND id <> ?", [$slot, (int) $p['id']]) > 0;
            if ($slot === null || $taken) {
                $slot = free_color_slot((int) $p['id']);
            }
        }
        db_exec('UPDATE projects SET title = ?, summary = ?, goal_amount = ?, status = ?, color_slot = ?, start_date = ?, target_date = ? WHERE id = ?',
            [$f['title'], $f['summary'] ?: null, $f['goal'], $f['status'], $slot, $f['start_date'], $f['target_date'], (int) $p['id']]);
        if ($p['gallery_id']) {
            db_exec('UPDATE galleries SET title = ? WHERE id = ?', [$f['title'], (int) $p['gallery_id']]);
        }
        log_activity($admin, 'project_updated', $f['title']);
        json_out(['ok' => true]);

    case 'delete':
        $admin = require_admin_api('users'); // only the super admin removes a project and its giving history
        $p = project_or_fail(input_int('id'));
        delete_project($p);
        log_activity($admin, 'project_deleted', $p['title']);
        json_out(['ok' => true]);

    case 'remove_samples':
        $admin = require_admin_api('users');
        $samples = db_all('SELECT * FROM projects WHERE is_sample = 1');
        foreach ($samples as $p) {
            delete_project($p);
        }
        log_activity($admin, 'samples_removed', count($samples) . ' sample projects');
        json_out(['ok' => true, 'removed' => count($samples)]);

    case 'clear_test_payments':
        // Before going live: remove mock/sandbox payments and the project gifts they created.
        $admin = require_admin_api('users');
        $pdo = db();
        $pdo->beginTransaction();
        $removedGifts = db_exec("DELETE c FROM contributions c JOIN mpesa_transactions t ON t.id = c.mpesa_txn_id WHERE t.env <> 'production'");
        $removed = db_exec("DELETE FROM mpesa_transactions WHERE env <> 'production'");
        $pdo->commit();
        log_activity($admin, 'test_payments_cleared', "$removed test payments, $removedGifts project gifts");
        json_out(['ok' => true, 'removed' => $removed]);

    case 'contribution_add':
        $admin = require_admin_api('finance');
        $p = project_or_fail(input_int('project_id'));
        $amount = input_money('amount');
        $source = input_str('source', 10);
        $date = input_date('received_on') ?? date('Y-m-d');
        if ($amount === null || $amount <= 0) {
            json_fail('Enter the amount received, in shillings.', 422);
        }
        if (!in_array($source, ['cash', 'bank', 'mpesa', 'other'], true)) {
            $source = 'cash';
        }
        if ($date > date('Y-m-d')) {
            json_fail('The date can’t be in the future.', 422);
        }
        db_exec('INSERT INTO contributions (project_id, amount, source, note, received_on, recorded_by) VALUES (?, ?, ?, ?, ?, ?)',
            [(int) $p['id'], $amount, $source, input_str('note', 255) ?: null, $date, $admin['id']]);
        log_activity($admin, 'giving_recorded', kes($amount) . ' to ' . $p['title'] . " ($source)");
        json_out(['ok' => true]);

    case 'contribution_delete':
        $admin = require_admin_api('finance');
        $c = db_one('SELECT c.*, p.title FROM contributions c JOIN projects p ON p.id = c.project_id WHERE c.id = ?', [input_int('id')]);
        if (!$c) {
            json_fail('That entry was already removed.', 404);
        }
        db_exec('DELETE FROM contributions WHERE id = ?', [(int) $c['id']]);
        log_activity($admin, 'giving_deleted', kes($c['amount']) . ' from ' . $c['title']);
        json_out(['ok' => true]);

    default:
        json_fail('Unknown request.', 400);
}

function delete_project(array $p): void
{
    $images = $p['gallery_id'] ? db_all('SELECT * FROM images WHERE gallery_id = ?', [(int) $p['gallery_id']]) : [];
    db_exec('DELETE FROM projects WHERE id = ?', [(int) $p['id']]);
    if ($p['gallery_id']) {
        db_exec('DELETE FROM galleries WHERE id = ?', [(int) $p['gallery_id']]);
    }
    foreach ($images as $img) {
        delete_image_files_if_unused($img['file_base'], $img['ext'], $img['widths']);
    }
}
