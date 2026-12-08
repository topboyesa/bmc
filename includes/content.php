<?php
defined('BMC') || exit;

require_once __DIR__ . '/images.php';

/**
 * Chart colours for projects, in a fixed order checked for colour-blind separation
 * against the chart card surface (#fffdf8). Each project keeps its slot for life so
 * its colour never changes when other projects come and go.
 */
const PROJECT_COLORS = ['#c7860e', '#00927a', '#8a4fa0', '#c1573b', '#2f6fb3', '#6d8f1f', '#5560c9', '#d0577e'];
const PROJECT_TRACKS = ['#f4e5c9', '#cce8df', '#e8dae6', '#f3dcd2', '#d5e1ea', '#e2e7cd', '#dddeef', '#f6dce0'];
const OTHER_COLOR = '#a39a8b';
const OTHER_TRACK = '#ece6db';

const PROJECT_STATUS_LABELS = [
    'ongoing'   => 'Ongoing',
    'planned'   => 'Planned',
    'completed' => 'Completed',
    'hidden'    => 'Hidden',
];

/** All galleries with their photos, keyed by slug, plus the ministries in tab order. */
function load_galleries(): array
{
    $galleries = db_all("SELECT id, slug, kind, title, blurb, sort_order FROM galleries WHERE kind <> 'project' ORDER BY sort_order, id");
    $images = db_all("SELECT i.* FROM images i JOIN galleries g ON g.id = i.gallery_id WHERE g.kind <> 'project' ORDER BY i.sort_order, i.id");
    $byId = [];
    foreach ($galleries as $g) {
        $g['id'] = (int) $g['id'];
        $g['images'] = [];
        $byId[$g['id']] = $g;
    }
    foreach ($images as $img) {
        $gid = (int) $img['gallery_id'];
        if (isset($byId[$gid])) {
            $byId[$gid]['images'][] = $img;
        }
    }
    $bySlug = [];
    $ministries = [];
    foreach ($byId as $g) {
        $bySlug[$g['slug']] = $g;
        if ($g['kind'] === 'ministry') {
            $ministries[] = $g;
        }
    }
    return ['by_slug' => $bySlug, 'ministries' => $ministries];
}

function project_color(?int $slot): string
{
    return ($slot !== null && isset(PROJECT_COLORS[$slot])) ? PROJECT_COLORS[$slot] : OTHER_COLOR;
}

function project_track(?int $slot): string
{
    return ($slot !== null && isset(PROJECT_TRACKS[$slot])) ? PROJECT_TRACKS[$slot] : OTHER_TRACK;
}

/** Lowest colour slot not used by another visible project, or null when all eight are taken. */
function free_color_slot(?int $exceptProjectId = null): ?int
{
    $rows = db_all("SELECT color_slot FROM projects WHERE status <> 'hidden' AND color_slot IS NOT NULL AND id <> ?", [(int) $exceptProjectId]);
    $used = array_map(fn ($r) => (int) $r['color_slot'], $rows);
    for ($slot = 0; $slot < count(PROJECT_COLORS); $slot++) {
        if (!in_array($slot, $used, true)) {
            return $slot;
        }
    }
    return null;
}

/**
 * Everything the projects section needs: projects with totals and photos, KPI figures,
 * and a month-by-month series for the giving-over-time chart.
 */
function load_projects_bundle(bool $includeHidden = false): array
{
    $where = $includeHidden ? '' : "WHERE p.status <> 'hidden'";
    $projects = db_all("
        SELECT p.*, COALESCE(SUM(c.amount), 0) AS raised, COUNT(c.id) AS gifts
        FROM projects p
        LEFT JOIN contributions c ON c.project_id = p.id
        $where
        GROUP BY p.id
        ORDER BY FIELD(p.status, 'ongoing', 'planned', 'completed', 'hidden'), p.sort_order, p.id
    ");

    $galleryIds = array_values(array_filter(array_map(fn ($p) => (int) $p['gallery_id'], $projects)));
    $photos = [];
    if ($galleryIds) {
        $in = implode(',', array_fill(0, count($galleryIds), '?'));
        foreach (db_all("SELECT * FROM images WHERE gallery_id IN ($in) ORDER BY sort_order, id", $galleryIds) as $img) {
            $photos[(int) $img['gallery_id']][] = $img;
        }
    }

    $totalRaised = 0.0;
    $totalGoal = 0.0;
    $ongoing = 0;
    foreach ($projects as &$p) {
        $p['id'] = (int) $p['id'];
        $p['gallery_id'] = $p['gallery_id'] !== null ? (int) $p['gallery_id'] : null;
        $p['color_slot'] = $p['color_slot'] !== null ? (int) $p['color_slot'] : null;
        $p['raised'] = (float) $p['raised'];
        $p['goal_amount'] = (float) $p['goal_amount'];
        $p['color'] = project_color($p['color_slot']);
        $p['track'] = project_track($p['color_slot']);
        $p['pct'] = $p['goal_amount'] > 0 ? min(100, (int) floor($p['raised'] / $p['goal_amount'] * 100)) : 0;
        $p['photos'] = $p['gallery_id'] ? ($photos[$p['gallery_id']] ?? []) : [];
        if ($p['status'] !== 'hidden') {
            $totalRaised += $p['raised'];
            $totalGoal += $p['goal_amount'];
            if ($p['status'] === 'ongoing') {
                $ongoing++;
            }
        }
    }
    unset($p);

    // Month labels: the last 12 months up to this one.
    $months = [];
    $cursor = new DateTime('first day of this month');
    $cursor->modify('-11 months');
    for ($i = 0; $i < 12; $i++) {
        $months[] = $cursor->format('Y-m');
        $cursor->modify('+1 month');
    }
    $visibleIds = array_map(fn ($p) => $p['id'], array_filter($projects, fn ($p) => $p['status'] !== 'hidden'));
    $series = [];
    foreach ($visibleIds as $id) {
        $series[$id] = array_fill(0, 12, 0.0);
    }
    $before = 0.0; // giving recorded before the 12-month window, so the running total starts right
    if ($visibleIds) {
        $in = implode(',', array_fill(0, count($visibleIds), '?'));
        $rows = db_all("SELECT project_id, DATE_FORMAT(received_on, '%Y-%m') AS ym, SUM(amount) AS total
                        FROM contributions WHERE project_id IN ($in) AND source <> 'opening' GROUP BY project_id, ym", $visibleIds);
        // Money raised before a project went online counts toward the running total, not any one month.
        $before += (float) db_val("SELECT COALESCE(SUM(amount), 0) FROM contributions WHERE project_id IN ($in) AND source = 'opening'", $visibleIds);
        $index = array_flip($months);
        foreach ($rows as $r) {
            $pid = (int) $r['project_id'];
            if (isset($index[$r['ym']])) {
                $series[$pid][$index[$r['ym']]] += (float) $r['total'];
            } elseif ($r['ym'] < $months[0]) {
                $before += (float) $r['total'];
            }
        }
    }

    $thisMonth = date('Y-m');
    $monthTotal = 0.0;
    foreach ($series as $vals) {
        $monthTotal += $vals[11];
    }

    return [
        'projects'     => $projects,
        'total_raised' => $totalRaised,
        'total_goal'   => $totalGoal,
        'ongoing'      => $ongoing,
        'this_month'   => $monthTotal,
        'month_key'    => $thisMonth,
        'months'       => $months,
        'series'       => $series,
        'before'       => $before,
        'has_samples'  => (bool) array_filter($projects, fn ($p) => (int) $p['is_sample'] === 1),
    ];
}

/** JSON for the giving-over-time chart (the browser draws it to the screen's width). */
function projects_chart_json(array $bundle): array
{
    $series = [];
    foreach ($bundle['projects'] as $p) {
        if ($p['status'] === 'hidden') {
            continue;
        }
        $series[] = [
            'id'     => $p['id'],
            'name'   => $p['title'],
            'color'  => $p['color'],
            'slot'   => $p['color_slot'],
            'values' => array_map(fn ($v) => round($v, 2), $bundle['series'][$p['id']] ?? []),
        ];
    }
    usort($series, fn ($a, $b) => ($a['slot'] ?? 99) <=> ($b['slot'] ?? 99));
    return [
        'months' => $bundle['months'],
        'series' => $series,
        'before' => round($bundle['before'], 2),
    ];
}

/** Donut slices: projects with money raised, in colour-slot order, at most six (the rest become "Other"). */
function donut_slices(array $projects): array
{
    $withMoney = array_values(array_filter($projects, fn ($p) => $p['status'] !== 'hidden' && $p['raised'] > 0));
    usort($withMoney, fn ($a, $b) => ($a['color_slot'] ?? 99) <=> ($b['color_slot'] ?? 99));
    $slices = [];
    $other = 0.0;
    $otherCount = 0;
    foreach ($withMoney as $i => $p) {
        $keep = count($withMoney) <= 6 || $i < 5;
        if ($keep && $p['color_slot'] !== null) {
            $slices[] = ['label' => $p['title'], 'value' => $p['raised'], 'color' => $p['color']];
        } else {
            $other += $p['raised'];
            $otherCount++;
        }
    }
    if ($other > 0) {
        $slices[] = ['label' => $otherCount === 1 ? 'Other project' : "Other projects ($otherCount)", 'value' => $other, 'color' => OTHER_COLOR];
    }
    return $slices;
}
