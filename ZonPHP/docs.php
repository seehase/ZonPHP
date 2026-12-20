<?php
global $params, $colors;

if (isset($_SERVER['REQUEST_METHOD']) && strtoupper((string)$_SERVER['REQUEST_METHOD']) !== 'GET' && strtoupper((string)$_SERVER['REQUEST_METHOD']) !== 'HEAD') {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit;
}

include_once __DIR__ . '/inc/init.php';
require_once __DIR__ . '/inc/markdown.php';

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
}

$lang = isset($_SESSION['language']) ? (string)$_SESSION['language'] : 'en';
$docs = discoverZonphpDocs(ROOT_DIR . '/docs', $lang);
$validSlugs = array_keys($docs);

$requestedSlug = isset($_GET['doc']) ? trim((string)$_GET['doc']) : '';
$activeDoc = null;
$notFound = false;

if ($requestedSlug === '') {
    if (count($docs) > 0) {
        $activeDoc = reset($docs);
    }
} elseif (isset($docs[$requestedSlug])) {
    $activeDoc = $docs[$requestedSlug];
} else {
    $notFound = true;
    http_response_code(404);
}

$renderedHtml = '';
if ($activeDoc !== null) {
    $rawMd = @file_get_contents($activeDoc['path']);
    if ($rawMd !== false) {
        $renderedHtml = renderMarkdownToSafeHtml($rawMd, $validSlugs);
    }
}

function escapeDocsHtml(string $val): string
{
    return htmlspecialchars($val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Temporarily disable auto-reload meta tag while reading documentation
$savedAutoReload = $params['autoReload'] ?? 0;
$params['autoReload'] = 0;
include_once __DIR__ . '/inc/header.php';
$params['autoReload'] = $savedAutoReload;
?>
<link rel="stylesheet" type="text/css" href="<?= escapeDocsHtml(HTML_PATH . 'inc/styles/docs.css?v=' . @filemtime(ROOT_DIR . '/inc/styles/docs.css')) ?>">

<div id="page-content">
    <div id="menu_header_index">
        <?php include_once ROOT_DIR . '/inc/topmenu.php'; ?>
    </div>

    <div class="zp-docs-wrapper">
        <aside class="zp-docs-card zp-docs-sidebar" aria-label="<?= escapeDocsHtml(getTxt('docs_select')) ?>">
            <div class="<?= HEADER_CLASS ?> zp-docs-card-header"><?= escapeDocsHtml(getTxt('docs_select')) ?></div>
            <div class="zp-docs-sidebar-body">
                <?php if (count($docs) === 0): ?>
                    <div class="zp-docs-empty"><?= escapeDocsHtml(getTxt('docs_empty')) ?></div>
                <?php else: ?>
                    <ul class="zp-docs-nav">
                        <?php foreach ($docs as $slug => $docInfo): ?>
                            <?php $isActive = ($activeDoc !== null && $activeDoc['slug'] === $slug); ?>
                            <li>
                                <a class="zp-docs-link<?= $isActive ? ' active' : '' ?>"
                                   href="<?= escapeDocsHtml(HTML_PATH . 'docs.php?doc=' . rawurlencode($slug)) ?>"<?= $isActive ? ' aria-current="page"' : '' ?>>
                                    <span class="zp-menu-label"><?= escapeDocsHtml($docInfo['title']) ?></span>
                                    <?php if ($isActive): ?>
                                        <i class="fas fa-check zp-menu-check" aria-hidden="true"></i>
                                    <?php endif; ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </aside>

        <main class="zp-docs-card zp-docs-content-card">
            <div class="<?= HEADER_CLASS ?> zp-docs-card-header">
                <?= escapeDocsHtml($activeDoc !== null ? $activeDoc['title'] : getTxt('docs_title')) ?>
            </div>
            <div class="zp-docs-content">
                <?php if ($notFound): ?>
                    <div class="zp-docs-alert">
                        <?= escapeDocsHtml(getTxt('docs_not_found')) ?>
                    </div>
                <?php elseif ($activeDoc === null): ?>
                    <div class="zp-docs-alert">
                        <?= escapeDocsHtml(getTxt('docs_empty')) ?>
                    </div>
                <?php else: ?>
                    <article class="zp-md-article">
                        <?= $renderedHtml ?>
                    </article>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <div id="footer_index">
        <?php include_once ROOT_DIR . '/inc/footer.php'; ?>
    </div>
    <br>
</div>
</body>
</html>
