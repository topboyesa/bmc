<?php
/**
 * Bumala Miracle Centre: the public website.
 * Photos, ministries and projects come from the database. Signed-in admins see edit
 * controls in place; ordinary visitors never download any of the admin code.
 */
define('APP_DEPTH', 0);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/render.php';
require __DIR__ . '/includes/mpesa.php';

try {
    $installed = app_installed();
} catch (Throwable $ex) {
    $installed = false;
}
if (!$installed) {
    http_response_code(503);
    $installUrl = url('install/');
    echo '<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . e(SITE_NAME) . '</title>'
       . '<body style="font-family:system-ui,sans-serif;background:#10192b;color:#f4efe2;display:grid;place-items:center;min-height:100vh;margin:0;text-align:center;padding:24px">'
       . '<div><h1 style="font-weight:600">' . e(SITE_NAME) . '</h1><p>The website is being set up.</p>'
       . (is_local_host() ? '<p><a style="color:#e8ac2e" href="' . e($installUrl) . '">Run the setup</a></p>' : '') . '</div></body>';
    exit;
}

$admin = current_admin();
$isAdmin = $admin !== null;
$csrf = $isAdmin ? csrf_token() : '';
$canMedia = admin_can($admin, 'media');
$canProjects = admin_can($admin, 'projects');
$canFinance = admin_can($admin, 'finance');
$canUsers = admin_can($admin, 'users');

$g = load_galleries();
$hero = $g['by_slug']['hero'] ?? ['id' => 0, 'kind' => 'hero', 'title' => 'Welcome banner', 'images' => []];
$life = $g['by_slug']['life'] ?? ['id' => 0, 'kind' => 'gallery', 'title' => 'Inside our gatherings', 'images' => []];
$poster = $g['by_slug']['mpesa'] ?? ['id' => 0, 'kind' => 'poster', 'title' => 'M-Pesa poster', 'images' => []];
$ministries = $g['ministries'];
if (!$isAdmin) {
    // Visitors only see ministries that have something to show.
    $ministries = array_values(array_filter($ministries, fn ($m) => $m['images'] || $m['blurb']));
}

$bundle = load_projects_bundle();
$projects = $bundle['projects'];
$showProjects = $projects || $canProjects;
$givable = array_values(array_filter($projects, fn ($p) => in_array($p['status'], ['ongoing', 'planned'], true)));
$heroFirst = $hero['images'][0] ?? null;

$carouselSizes = SIZES_CAROUSEL;
$prev = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 5l-7 7 7 7"/></svg>';
$next = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 5l7 7-7 7"/></svg>';

function carousel_controls(string $prev, string $next): string
{
    return '<button class="carousel-btn prev" data-prev aria-label="Previous photo">' . $prev . '</button>'
         . '<button class="carousel-btn next" data-next aria-label="Next photo">' . $next . '</button>'
         . '<div class="carousel-dots" data-dots></div>';
}

/** Empty photo area: visitors see nothing, admins see an invitation to add photos. */
function empty_gallery(array $gallery, bool $canEdit): string
{
    if (!$canEdit) {
        return '';
    }
    return '<div class="gallery-empty admin-only" data-gallery-id="' . (int) $gallery['id'] . '">'
         . icon('photos', 'icon icon-lg') . '<p>No photos here yet.</p>'
         . '<button type="button" class="tool-btn tool-btn-primary" data-action="upload" data-gallery-id="' . (int) $gallery['id'] . '" data-gallery-title="' . e($gallery['title']) . '" data-gallery-kind="' . e($gallery['kind']) . '">'
         . icon('plus') . '<span>Add photos</span></button></div>';
}
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Highway Evangelistic Ministries</title>
<meta name="description" content="Bumala Miracle Centre: a place of divine encounters, restoration, and empowering lives through the word of faith. Join us Sundays 9:00AM–1:00PM.">
<meta name="theme-color" content="#10192b">
<?php if ($heroFirst): ?>
<link rel="preload" as="image" imagesrcset="<?= e(image_srcset($heroFirst)) ?>" imagesizes="<?= e(SIZES_HERO) ?>" fetchpriority="high">
<?php endif; ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,300;0,9..144,500;0,9..144,600;1,9..144,400&family=Public+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('style.css')) ?>">
<?php if ($isAdmin): ?>
<meta name="csrf-token" content="<?= e($csrf) ?>">
<link rel="stylesheet" href="<?= e(asset('admin/admin.css')) ?>">
<?php endif; ?>
</head>
<body class="<?= $isAdmin ? 'is-admin' : '' ?>">

<a class="skip-link" href="#main">Skip to main content</a>

<!-- ============ HEADER ============ -->
<header class="site-header" id="site-header">
    <div class="header-inner">
        <a href="#home" class="logo">Highway Evangelistic Ministries</a>

        <button class="nav-toggle" id="navToggle" aria-expanded="false" aria-controls="primaryNav" aria-label="Open menu">
            <span></span><span></span><span></span>
        </button>

        <nav class="navbar" id="primaryNav">
            <ul>
                <li><a href="#home">Home</a></li>
                <li><a href="#services">Sunday Service</a></li>
                <li><a href="#ministries">Ministries</a></li>
                <li><a href="#about">About Us</a></li>
                <li><a href="#giving">Giving</a></li>
                <?php if ($showProjects): ?><li><a href="#projects">Projects</a></li><?php endif; ?>
                <li><a href="#contact">Contact</a></li>
            </ul>
        </nav>
    </div>
</header>

<main id="main">

    <!-- ============ HERO ============ -->
    <section class="hero" id="home">
        <div class="hero-bg" data-carousel data-gallery="<?= (int) $hero['id'] ?>" aria-hidden="true">
            <div class="carousel-track"><?= render_slides($hero['images'], SIZES_HERO, true, true) ?></div>
        </div>
        <div class="hero-overlay" aria-hidden="true"></div>
        <?php if ($canMedia): ?><?= render_photo_tools($hero, 'Add banner photos', true, 'photo-tools-hero') ?><?php endif; ?>
        <div class="hero-content">
            <p class="eyebrow">Bumala Miracle Centre</p>
            <h1>Welcome</h1>
            <p class="hero-lede">Come as you are and meet God in worship, the word, and a family that
                walks with you all week long.</p>
            <p class="hero-meta">Sundays &middot; 9:00&nbsp;AM &ndash; 1:00&nbsp;PM</p>
            <div class="hero-actions">
                <a href="#services" class="btn btn-primary">Plan your visit</a>
            </div>
        </div>
    </section>

    <!-- ============ SUNDAY SERVICE ============ -->
    <section class="section" id="services">
        <div class="section-inner">
            <p class="eyebrow">Sunday Gathering</p>
            <h2>What to expect</h2>
            <p class="section-lede">One family, gathered every week to worship, learn, and grow together —
                whether it's your first Sunday or your five-hundredth.</p>

            <div class="info-grid">
                <div class="info-card">
                    <span class="info-card-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M9 18V5l11-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="17" cy="16" r="3"/></svg>
                    </span>
                    <h3>Worship &amp; the Word</h3>
                    <p>Praise, prayer, and preaching that centres every gathering on scripture.</p>
                </div>
                <div class="info-card">
                    <span class="info-card-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 20s-7-4.4-7-10a5 5 0 0 1 9-3 5 5 0 0 1 9 3c0 5.6-7 10-7 10z" transform="scale(0.9) translate(1.3,1.3)"/><path d="M2 20h20"/></svg>
                    </span>
                    <h3>Sunday School</h3>
                    <p>Age-appropriate teaching for children, running alongside the main service.</p>
                </div>
                <div class="info-card">
                    <span class="info-card-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="8" cy="9" r="3"/><circle cx="16" cy="9" r="3"/><path d="M2 21c0-3.3 2.7-6 6-6s6 2.7 6 6M10 21c0-3.3 2.7-6 6-6s6 2.7 6 6"/></svg>
                    </span>
                    <h3>Fellowship</h3>
                    <p>Tea and conversation after the service — the best place to meet the family.</p>
                </div>
            </div>
        </div>
        <div class="divider" aria-hidden="true"></div>
    </section>

    <!-- ============ GALLERY: CONGREGATION ============ -->
    <?php if ($life['images'] || $canMedia): ?>
    <section class="section section-tinted" aria-labelledby="lifeHeading">
        <div class="section-inner">
            <p class="eyebrow">Life at Bumala</p>
            <h2 id="lifeHeading">Inside our gatherings</h2>
        </div>
        <?php if ($life['images']): ?>
        <div class="carousel" data-carousel data-gallery="<?= (int) $life['id'] ?>" aria-roledescription="carousel" aria-label="Photos from our services">
            <div class="carousel-track"><?= render_slides($life['images'], $carouselSizes) ?></div>
            <?php if ($canMedia): ?><?= render_photo_tools($life) ?><?php endif; ?>
            <?= carousel_controls($prev, $next) ?>
        </div>
        <?php else: ?>
        <div class="carousel"><?= empty_gallery($life, $canMedia) ?></div>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <!-- ============ MINISTRIES (tabbed galleries) ============ -->
    <section class="section" id="ministries">
        <div class="section-inner">
            <p class="eyebrow">Get Involved</p>
            <h2>Our ministries</h2>
            <p class="section-lede">Every member has a place to belong and a place to serve. Explore what
                each group is about.</p>

            <div class="tabs" role="tablist" aria-label="Ministries">
                <?php foreach ($ministries as $i => $m): ?>
                <button role="tab" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>" aria-controls="panel-<?= e($m['slug']) ?>" id="tab-<?= e($m['slug']) ?>"
                        class="tab<?= $i === 0 ? ' active' : '' ?>" data-tab="<?= e($m['slug']) ?>"<?= $i === 0 ? '' : ' tabindex="-1"' ?>><?= e($m['title']) ?></button>
                <?php endforeach; ?>
                <?php if ($canMedia): ?>
                <button type="button" class="tab tab-add admin-only" data-admin="add-ministry"><?= icon('plus') ?> Add ministry</button>
                <?php endif; ?>
            </div>
        </div>

        <?php foreach ($ministries as $i => $m): ?>
        <div class="tab-panel<?= $i === 0 ? ' active' : '' ?>" id="panel-<?= e($m['slug']) ?>" role="tabpanel" aria-labelledby="tab-<?= e($m['slug']) ?>" data-panel="<?= e($m['slug']) ?>"<?= $i === 0 ? '' : ' hidden' ?>>
            <div class="tab-blurb-row">
                <?php if ($m['blurb']): ?><p class="tab-blurb"><?= e($m['blurb']) ?></p><?php endif; ?>
                <?php if ($canMedia): ?>
                <div class="ministry-tools admin-only">
                    <button type="button" class="tool-btn tool-btn-quiet" data-admin="edit-ministry" data-id="<?= (int) $m['id'] ?>" data-title="<?= e($m['title']) ?>" data-blurb="<?= e((string) $m['blurb']) ?>"><?= icon('edit') ?><span>Edit ministry</span></button>
                </div>
                <?php endif; ?>
            </div>
            <?php if ($m['images']): ?>
            <div class="carousel" data-carousel data-gallery="<?= (int) $m['id'] ?>" aria-roledescription="carousel" aria-label="Photos of <?= e($m['title']) ?>">
                <div class="carousel-track"><?= render_slides($m['images'], $carouselSizes) ?></div>
                <?php if ($canMedia): ?><?= render_photo_tools($m, 'Add photos') ?><?php endif; ?>
                <?= carousel_controls($prev, $next) ?>
            </div>
            <?php else: ?>
            <div class="carousel"><?= empty_gallery($m, $canMedia) ?></div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
        <div class="divider" aria-hidden="true"></div>
    </section>

    <!-- ============ ABOUT ============ -->
    <section class="section section-tinted" id="about">
        <div class="section-inner section-inner-narrow">
            <p class="eyebrow">About Us</p>
            <h2>Divine encounters, restoration, and faith</h2>
            <p class="section-lede">Bumala Miracle Centre is a place of divine encounters, restoration, and
                empowering lives through the word of faith. We're a family of believers, elders, deacons, and
                ministry teams committed to worship, discipleship, and serving one another — in church on
                Sunday and in homes throughout the week.</p>
        </div>
    </section>

    <!-- ============ GIVING ============ -->
    <section class="page-title-banner" id="giving">
        <p class="eyebrow eyebrow-light">Giving</p>
        <h1>Sow into the work of God at Bumala</h1>
        <p>"Give, and it shall be given unto you." Your generosity keeps our ministries and outreach running.</p>
    </section>

    <section class="giving-section">
        <div class="giving-container">
            <div class="giving-card mpesa-card">
                <div class="mpesa-main">
                    <span class="giving-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="5" y="2" width="14" height="20" rx="2"/><path d="M9 18h6"/></svg>
                    </span>
                    <h2>Give via M-Pesa</h2>
                    <p>Enter your number and amount, and a payment request pops up on your phone. Confirm it with your M-Pesa PIN.</p>
                    <button type="button" class="btn btn-mpesa" data-give>Give with M-Pesa</button>
                    <?php if (GIVING_PAYBILL !== ''): ?>
                    <dl class="manual-pay">
                        <div><dt>Prefer the M-Pesa menu? Pay Bill</dt><dd><?= e(GIVING_PAYBILL) ?></dd></div>
                        <?php if (GIVING_ACCOUNT !== ''): ?><div><dt>Account no.</dt><dd><?= e(GIVING_ACCOUNT) ?></dd></div><?php endif; ?>
                    </dl>
                    <?php endif; ?>
                </div>
                <div class="mpesa-poster-wrap" data-gallery="<?= (int) $poster['id'] ?>">
                    <?php if ($poster['images']): ?>
                    <button type="button" class="poster-btn" data-give aria-label="Give with M-Pesa">
                        <?= render_img($poster['images'][0], SIZES_POSTER, ['class' => 'payment-poster']) ?>
                    </button>
                    <?php endif; ?>
                    <?php if ($canMedia): ?><?= render_photo_tools($poster, $poster['images'] ? 'Replace poster' : 'Add poster', false, 'photo-tools-poster') ?><?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <!-- ============ PROJECTS ============ -->
    <?php if ($showProjects): ?>
    <section class="projects-section" id="projects" aria-labelledby="projectsHeading">
        <div class="section-inner">
            <div class="projects-head">
                <div>
                    <p class="eyebrow">Church projects</p>
                    <h2 id="projectsHeading">What your giving is building</h2>
                    <p class="section-lede">Each project shows how much has come in and how far there is to go. Pick one and give to it straight from your phone.</p>
                </div>
                <?php if ($canProjects): ?>
                <button type="button" class="btn-add-project admin-only" data-admin="add-project"><?= icon('plus') ?> Add project</button>
                <?php endif; ?>
            </div>

            <?php if (!$projects): ?>
            <div class="projects-empty admin-only">
                <?= icon('building', 'icon icon-lg') ?>
                <h3>No projects on the website yet</h3>
                <p>Add the church’s first project with its goal. The charts appear here as soon as giving is recorded.</p>
                <button type="button" class="btn-add-project" data-admin="add-project"><?= icon('plus') ?> Add project</button>
            </div>
            <?php else: ?>

            <dl class="kpi-strip">
                <div class="kpi"><dt>Raised so far</dt><dd><?= e(kes_compact($bundle['total_raised'])) ?></dd></div>
                <div class="kpi"><dt>Combined goal</dt><dd><?= e(kes_compact($bundle['total_goal'])) ?></dd></div>
                <div class="kpi"><dt>Projects underway</dt><dd><?= (int) $bundle['ongoing'] ?></dd></div>
                <div class="kpi"><dt>Given this month</dt><dd><?= e(kes_compact($bundle['this_month'])) ?></dd></div>
            </dl>

            <?php $slices = donut_slices($projects); ?>
            <div class="viz-grid">
                <figure class="viz-card viz-share">
                    <figcaption>
                        <h3>Where project giving has gone</h3>
                        <p>Share of <?= e(kes($bundle['total_raised'])) ?> raised</p>
                    </figcaption>
                    <div class="donut-layout">
                        <div class="donut-wrap">
                            <?= render_donut($slices, $bundle['total_raised']) ?>
                            <div class="donut-center" aria-hidden="true">
                                <span class="donut-total"><?= e(kes_compact($bundle['total_raised'], false)) ?></span>
                                <span class="donut-unit">KES raised</span>
                            </div>
                        </div>
                        <ul class="donut-legend">
                            <?php foreach ($slices as $s): $share = $bundle['total_raised'] > 0 ? $s['value'] / $bundle['total_raised'] * 100 : 0; ?>
                            <li>
                                <span class="key" style="background:<?= e($s['color']) ?>"></span>
                                <span class="legend-text">
                                    <span class="legend-name"><?= e($s['label']) ?></span>
                                    <span class="legend-val"><?= e(kes_compact($s['value'])) ?> <small>· <?= $share < 1 ? '&lt;1' : round($share) ?>%</small></span>
                                </span>
                            </li>
                            <?php endforeach; ?>
                            <?php if (!$slices): ?><li class="muted">No giving recorded yet.</li><?php endif; ?>
                        </ul>
                    </div>
                </figure>

                <figure class="viz-card viz-progress">
                    <figcaption>
                        <h3>Progress toward each goal</h3>
                        <p>Raised so far against what each project needs</p>
                    </figcaption>
                    <ul class="meter-list">
                        <?php foreach ($projects as $p): ?>
                        <li class="meter-row" style="--c:<?= e($p['color']) ?>;--track:<?= e($p['track']) ?>">
                            <span class="meter-name"><?= e($p['title']) ?><?php if ($p['status'] === 'completed'): ?> <span class="done-tag"><?= icon('check') ?>Done</span><?php endif; ?></span>
                            <span class="meter-pct"><?= (int) $p['pct'] ?>%</span>
                            <span class="meter-track" role="progressbar" aria-label="<?= e($p['title']) ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int) $p['pct'] ?>"><span class="meter-fill" style="width:<?= max(0, min(100, $p['goal_amount'] > 0 ? $p['raised'] / $p['goal_amount'] * 100 : 0)) ?>%"></span></span>
                            <span class="meter-figs"><?= e(kes_compact($p['raised'])) ?> of <?= e(kes_compact($p['goal_amount'], false)) ?></span>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </figure>

                <figure class="viz-card viz-time" id="vizTime">
                    <div class="viz-time-head">
                        <figcaption>
                            <h3>Giving over time</h3>
                            <p data-time-sub>Given each month to all projects, last 12 months</p>
                        </figcaption>
                        <div class="seg-toggle" role="group" aria-label="Chart view">
                            <button type="button" data-view="monthly" aria-pressed="true">Monthly</button>
                            <button type="button" data-view="total" aria-pressed="false">Running total</button>
                        </div>
                    </div>
                    <div class="time-chart" data-time-chart role="img" aria-label="Project giving per month for the last 12 months. The same figures are in the table below."></div>
                    <ul class="time-legend" data-time-legend></ul>
                </figure>
            </div>

            <details class="viz-table">
                <summary>Show these figures as a table</summary>
                <div class="table-scroll">
                    <table>
                        <caption>Projects</caption>
                        <thead><tr><th scope="col">Project</th><th scope="col">Status</th><th scope="col" class="num">Raised</th><th scope="col" class="num">Goal</th><th scope="col" class="num">Funded</th></tr></thead>
                        <tbody>
                        <?php foreach ($projects as $p): ?>
                            <tr><th scope="row"><?= e($p['title']) ?></th><td><?= e(PROJECT_STATUS_LABELS[$p['status']]) ?></td><td class="num"><?= e(kes($p['raised'])) ?></td><td class="num"><?= e(kes($p['goal_amount'])) ?></td><td class="num"><?= (int) $p['pct'] ?>%</td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <table>
                        <caption>Given per month (all projects)</caption>
                        <thead><tr><th scope="col">Month</th><th scope="col" class="num">Given</th></tr></thead>
                        <tbody>
                        <?php foreach ($bundle['months'] as $i => $ym): $sum = 0; foreach ($bundle['series'] as $vals) { $sum += $vals[$i]; } ?>
                            <tr><th scope="row"><?= e(date('M Y', strtotime($ym . '-01'))) ?></th><td class="num"><?= e(kes($sum)) ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </details>

            <div class="project-grid">
                <?php foreach ($projects as $p):
                    $cover = $p['photos'][0] ?? null;
                    $photoData = array_map(fn ($img) => ['src' => image_pick($img, 960), 'srcset' => image_srcset($img), 'alt' => $img['alt'] ?: $p['title'], 'color' => $img['color']], $p['photos']);
                    $projGallery = ['id' => (int) $p['gallery_id'], 'kind' => 'project', 'title' => $p['title'], 'images' => $p['photos']];
                ?>
                <article class="project-card status-<?= e($p['status']) ?>" style="--c:<?= e($p['color']) ?>;--track:<?= e($p['track']) ?>" data-project-id="<?= (int) $p['id'] ?>">
                    <div class="project-media" data-gallery="<?= (int) $p['gallery_id'] ?>">
                        <?php if ($cover): ?>
                        <button type="button" class="project-photo-btn" data-lightbox='<?= e(json_encode($photoData, JSON_UNESCAPED_SLASHES)) ?>' aria-label="View photos of <?= e($p['title']) ?>" style="background-color:<?= e($cover['color']) ?>">
                            <?= render_img($cover, SIZES_CARD) ?>
                            <?php if (count($p['photos']) > 1): ?><span class="photo-count"><?= icon('photos') ?><?= count($p['photos']) ?> photos</span><?php endif; ?>
                        </button>
                        <?php else: ?>
                        <div class="project-placeholder" aria-hidden="true"><?= icon('building', 'icon icon-lg') ?></div>
                        <?php endif; ?>
                        <?php if ($canProjects && $p['gallery_id']): ?><?= render_photo_tools($projGallery, 'Add photos', true, 'photo-tools-card') ?><?php endif; ?>
                    </div>
                    <div class="project-body">
                        <p class="project-status"><span class="status-chip"><?= $p['status'] === 'completed' ? icon('check') : '' ?><?= e(PROJECT_STATUS_LABELS[$p['status']]) ?></span>
                            <?php if ($p['status'] !== 'completed' && $p['target_date']): ?><span class="project-target"><?= icon('calendar') ?>Target <?= e(nice_date($p['target_date'], 'M Y')) ?></span><?php endif; ?>
                        </p>
                        <h3><?= e($p['title']) ?></h3>
                        <?php if ($p['summary']): ?><p class="project-summary"><?= e($p['summary']) ?></p><?php endif; ?>
                        <div class="project-progress">
                            <div class="project-figs"><span><b><?= e(kes($p['raised'])) ?></b> raised of <?= e(kes($p['goal_amount'])) ?></span><span class="project-pct"><?= (int) $p['pct'] ?>%</span></div>
                            <span class="meter-track meter-track-lg" aria-hidden="true"><span class="meter-fill" style="width:<?= max(0, min(100, $p['goal_amount'] > 0 ? $p['raised'] / $p['goal_amount'] * 100 : 0)) ?>%"></span></span>
                        </div>
                        <?php if (in_array($p['status'], ['ongoing', 'planned'], true)): ?>
                        <button type="button" class="btn-give-project" data-give data-project="<?= (int) $p['id'] ?>">Give to this project</button>
                        <?php endif; ?>
                        <?php if ($canProjects || $canFinance): ?>
                        <div class="card-admin admin-only">
                            <?php if ($canProjects): ?>
                            <button type="button" class="tool-btn tool-btn-quiet" data-admin="edit-project" data-project='<?= e(json_encode([
                                'id' => $p['id'], 'title' => $p['title'], 'summary' => (string) $p['summary'], 'goal' => $p['goal_amount'],
                                'status' => $p['status'], 'start_date' => $p['start_date'], 'target_date' => $p['target_date'],
                            ], JSON_UNESCAPED_SLASHES)) ?>'><?= icon('edit') ?><span>Edit</span></button>
                            <?php endif; ?>
                            <?php if ($canFinance): ?>
                            <button type="button" class="tool-btn tool-btn-quiet" data-admin="record-giving" data-project-id="<?= (int) $p['id'] ?>" data-project-title="<?= e($p['title']) ?>"><?= icon('coins') ?><span>Record giving</span></button>
                            <?php endif; ?>
                            <?php if ($canUsers): ?>
                            <button type="button" class="tool-btn tool-btn-quiet danger" data-admin="delete-project" data-project-id="<?= (int) $p['id'] ?>" data-project-title="<?= e($p['title']) ?>"><?= icon('trash') ?><span>Delete</span></button>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </section>
    <?php endif; ?>

    <!-- ============ CONTACT ============ -->
    <section class="contact-section" id="contact">
        <div class="contact-container">
            <div class="contact-info">
                <p class="eyebrow">Contact Us</p>
                <h2>We'd love to hear from you</h2>
                <p>Have a question, a prayer request, or want to visit a home cell near you? Reach out.</p>

                <div class="info-item">
                    <span class="info-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 21s7-6.6 7-11.5A7 7 0 0 0 5 9.5C5 14.4 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.3"/></svg>
                    </span>
                    <div>
                        <h3>Visit</h3>
                        <p>P.O. Box 1 &ndash; 50404, Bumala, Kenya</p>
                    </div>
                </div>

                <div class="info-item">
                    <span class="info-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6 19.8 19.8 0 0 1-3.1-8.7A2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.3 1.8.6 2.7a2 2 0 0 1-.4 2.1L8 9.9a16 16 0 0 0 6 6l1.4-1.4a2 2 0 0 1 2.1-.4c.9.3 1.8.5 2.7.6a2 2 0 0 1 1.8 2z"/></svg>
                    </span>
                    <div>
                        <h3>Call</h3>
                        <p><a href="tel:+254717426688">+254 717 426688</a> &middot; <a href="tel:+254738750407">0738 750407</a></p>
                    </div>
                </div>

                <div class="info-item">
                    <span class="info-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="M2 6l10 7 10-7"/></svg>
                    </span>
                    <div>
                        <h3>Email</h3>
                        <p><a href="mailto:jamesomemoh@gmail.com">jamesomemoh@gmail.com</a></p>
                    </div>
                </div>
            </div>
        </div>
    </section>

</main>

<!-- ============ FOOTER ============ -->
<footer class="main-footer">
    <div class="footer-content">
        <div class="footer-brand">
            <h3>Bumala Miracle Centre</h3>
            <p>A place of divine encounters, restoration, and empowering lives through the word of faith.</p>
        </div>
        <div class="footer-links">
            <h4>Quick Links</h4>
            <ul>
                <li><a href="#services">Sunday Service</a></li>
                <li><a href="#ministries">Ministries</a></li>
                <li><a href="#about">About Us</a></li>
                <li><a href="#giving">Giving</a></li>
                <?php if ($showProjects): ?><li><a href="#projects">Projects</a></li><?php endif; ?>
                <li><a href="#contact">Contact</a></li>
            </ul>
        </div>
        <div class="footer-hours">
            <h4>Gathering Times</h4>
            <p>Sunday Service: 9:00 AM &ndash; 1:00 PM</p>
            <p>Home Cells: weekly, Mondays</p>
        </div>
    </div>
    <p class="footer-bottom">&copy; <span id="year"><?= date('Y') ?></span> Bumala Miracle Centre. All rights reserved.
        <a class="staff-link" href="<?= e(url($isAdmin ? 'admin/' : 'admin/login.php')) ?>"><?= $isAdmin ? 'Dashboard' : 'Staff sign in' ?></a></p>
</footer>

<!-- ============ GIVE WITH M-PESA ============ -->
<dialog class="give-dialog" id="giveDialog" aria-labelledby="giveTitle">
    <div class="give-step" data-step="form">
        <div class="give-head">
            <span class="give-mark" aria-hidden="true"><?= icon('phone') ?></span>
            <div>
                <h2 id="giveTitle">Give with M-Pesa</h2>
                <p>A payment request will pop up on your phone.</p>
            </div>
            <button type="button" class="dialog-close" data-close aria-label="Close"><?= icon('close') ?></button>
        </div>
        <form class="give-form" id="giveForm" novalidate>
            <fieldset class="amount-field">
                <legend>Amount (KES)</legend>
                <div class="amount-chips">
                    <?php foreach ([100, 200, 500, 1000, 2000, 5000] as $amt): ?>
                    <button type="button" class="chip" data-amount="<?= $amt ?>" aria-pressed="false"><?= number_format($amt) ?></button>
                    <?php endforeach; ?>
                </div>
                <label class="sr-only" for="giveAmount">Amount in shillings</label>
                <input id="giveAmount" name="amount" inputmode="numeric" autocomplete="off" placeholder="Or type an amount" maxlength="7">
            </fieldset>
            <label class="field">Giving towards
                <select name="purpose" id="givePurpose">
                    <option value="tithe">Tithe</option>
                    <option value="offering" selected>Offering</option>
                    <option value="thanksgiving">Thanksgiving</option>
                    <?php if ($givable): ?>
                    <optgroup label="Church projects">
                        <?php foreach ($givable as $p): ?><option value="project:<?= (int) $p['id'] ?>"><?= e($p['title']) ?></option><?php endforeach; ?>
                    </optgroup>
                    <?php endif; ?>
                </select>
            </label>
            <label class="field">M-Pesa phone number
                <input name="phone" id="givePhone" type="tel" inputmode="tel" autocomplete="tel" placeholder="0712 345 678" maxlength="16">
            </label>
            <label class="hp" aria-hidden="true">Leave this empty<input type="text" name="website" tabindex="-1" autocomplete="off"></label>
            <p class="form-msg" data-give-error role="alert" hidden></p>
            <button type="submit" class="btn btn-mpesa btn-block" data-give-submit>Send payment request</button>
            <p class="give-fineprint">You confirm on your phone with your M-Pesa PIN. Nothing is taken until you do.<?= mpesa_env() === 'mock' ? ' <b>Test mode: no real money moves.</b>' : '' ?></p>
        </form>
    </div>

    <div class="give-step give-wait" data-step="wait" hidden>
        <button type="button" class="dialog-close" data-close aria-label="Close"><?= icon('close') ?></button>
        <div class="phone-pulse" aria-hidden="true"><?= icon('phone', 'icon icon-xl') ?></div>
        <h2>Check your phone</h2>
        <p>Enter your M-Pesa PIN to give <b data-give-amount></b> to Bumala Miracle Centre.</p>
        <p class="give-status" data-give-status role="status">Waiting for your confirmation…</p>
        <div class="wait-bar" aria-hidden="true"><span></span></div>
        <button type="button" class="btn-text" data-give-back>Change the number or amount</button>
    </div>

    <div class="give-step give-done" data-step="done" hidden>
        <div class="done-mark" aria-hidden="true"><?= icon('check', 'icon icon-xl') ?></div>
        <h2>Asante!</h2>
        <p data-give-done-msg>Your gift was received.</p>
        <p class="give-receipt" data-give-receipt hidden></p>
        <button type="button" class="btn btn-primary" data-close>Done</button>
    </div>

    <div class="give-step give-fail" data-step="fail" hidden>
        <button type="button" class="dialog-close" data-close aria-label="Close"><?= icon('close') ?></button>
        <h2>The payment didn’t go through</h2>
        <p data-give-fail-msg></p>
        <button type="button" class="btn btn-mpesa" data-give-retry>Try again</button>
        <?php if (GIVING_PAYBILL !== ''): ?><p class="give-fineprint">Or pay from the M-Pesa menu: Pay Bill <?= e(GIVING_PAYBILL) ?>, account <?= e(GIVING_ACCOUNT) ?>.</p><?php endif; ?>
    </div>
</dialog>

<!-- ============ PROJECT PHOTOS ============ -->
<dialog class="lightbox" id="lightbox" aria-label="Project photos">
    <button type="button" class="dialog-close light" data-close aria-label="Close"><?= icon('close') ?></button>
    <figure class="lightbox-figure"><img alt="" data-lb-img><figcaption data-lb-cap></figcaption></figure>
    <button type="button" class="carousel-btn prev" data-lb-prev aria-label="Previous photo"><?= $prev ?></button>
    <button type="button" class="carousel-btn next" data-lb-next aria-label="Next photo"><?= $next ?></button>
</dialog>

<?php if ($isAdmin): ?>
<!-- ============ ADMIN BAR (signed-in admins only) ============ -->
<div class="admin-bar" role="region" aria-label="Admin tools">
    <span class="admin-who"><span class="live-dot" aria-hidden="true"></span><span>Editing as <b><?= e($admin['name']) ?></b><span class="admin-role"> · <?= e(ROLE_LABELS[$admin['role']]) ?></span></span></span>
    <?php if ($admin['must_change_password']): ?>
    <a class="admin-bar-warn" href="<?= e(url('admin/#account')) ?>">Set your own password first</a>
    <?php elseif ($bundle['has_samples'] && $canUsers): ?>
    <a class="admin-bar-warn" href="<?= e(url('admin/#overview')) ?>">Sample projects are showing</a>
    <?php endif; ?>
    <a class="admin-bar-btn" href="<?= e(url('admin/')) ?>"><?= icon('grid') ?><span>Dashboard</span></a>
    <button type="button" class="admin-bar-btn" data-admin-preview aria-pressed="false"><?= icon('eye') ?><span>Preview as visitor</span></button>
    <form method="post" action="<?= e(url('admin/logout.php')) ?>"><input type="hidden" name="_csrf" value="<?= e($csrf) ?>"><button type="submit" class="admin-bar-btn"><?= icon('logout') ?><span>Sign out</span></button></form>
</div>
<?php endif; ?>

<?php if ($projects): ?>
<script type="application/json" id="projectsData"><?= json_encode(projects_chart_json($bundle), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<?php endif; ?>
<script>window.BMC = <?= json_encode(['api' => url('api/'), 'maxUploadMb' => MAX_UPLOAD_MB], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>;</script>
<script src="<?= e(asset('script.js')) ?>" defer></script>
<?php if ($projects): ?><script src="<?= e(asset('js/charts.js')) ?>" defer></script><?php endif; ?>
<?php if ($isAdmin): ?>
<script>window.BMC_ADMIN = <?= json_encode([
    'api' => url('api/'),
    'csrf' => $csrf,
    'perms' => $admin['perms'],
    'page' => 'site',
    'mustChangePassword' => (bool) $admin['must_change_password'],
    'statuses' => PROJECT_STATUS_LABELS,
    'maxUploadMb' => MAX_UPLOAD_MB,
], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<script src="<?= e(asset('admin/admin.js')) ?>" defer></script>
<?php endif; ?>
</body>
</html>
