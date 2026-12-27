<?php
global $params, $colors, $zonPHPSessionID;

if (isset($_SERVER['REQUEST_METHOD'])
    && strtoupper((string)$_SERVER['REQUEST_METHOD']) !== 'GET'
    && strtoupper((string)$_SERVER['REQUEST_METHOD']) !== 'HEAD'
) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit;
}

include_once __DIR__ . '/inc/init.php';
require_once __DIR__ . '/inc/legal.php';

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
}

$lang = isset($_SESSION['language']) ? (string)$_SESSION['language'] : 'en';
$showImpressum = isLegalTypeEnabled('impressum', $params);
$showPrivacy = isLegalTypeEnabled('privacy', $params);

$requestedRaw = isset($_GET['type']) ? (string)$_GET['type'] : '';
$activeType = null;
if ($requestedRaw === '') {
    if ($showImpressum) {
        $activeType = 'impressum';
    } elseif ($showPrivacy) {
        $activeType = 'privacy';
    }
} else {
    $normalized = normalizeLegalType($requestedRaw);
    if ($normalized !== null && isLegalTypeEnabled($normalized, $params)) {
        $activeType = $normalized;
    }
}

$notFound = ($activeType === null);
$renderedHtml = '';
$pageHeading = getTxt('legal_title');

if (!$notFound) {
    $pageHeading = ($activeType === 'privacy') ? getTxt('legal_privacy') : getTxt('legal_impressum');
    $templatePath = resolveLegalTemplatePath(ROOT_DIR . '/legal', $activeType, $lang);
    if ($templatePath === null) {
        $notFound = true;
    } else {
        $rawMd = @file_get_contents($templatePath);
        if ($rawMd === false) {
            $notFound = true;
        } else {
            $preparedMd = renderLegalTemplateMarkdown($rawMd, $params, $lang, (string)($zonPHPSessionID ?? ''));
            $renderedHtml = renderMarkdownToSafeHtml($preparedMd);
        }
    }
}

if ($notFound) {
    http_response_code(404);
}

$legalNav = array();
if ($showImpressum) {
    $legalNav['impressum'] = getTxt('legal_impressum');
}
if ($showPrivacy) {
    $legalNav['privacy'] = getTxt('legal_privacy');
}

// Temporarily disable auto-reload meta tag while reading legal pages
$savedAutoReload = $params['autoReload'] ?? 0;
$params['autoReload'] = 0;
include_once __DIR__ . '/inc/header.php';
$params['autoReload'] = $savedAutoReload;
?>
<link rel="stylesheet" type="text/css" href="<?= h(HTML_PATH . 'inc/styles/docs.css?v=' . @filemtime(ROOT_DIR . '/inc/styles/docs.css')) ?>">

<div id="page-content">
    <div id="menu_header_index">
        <?php include_once ROOT_DIR . '/inc/topmenu.php'; ?>
    </div>

    <div class="zp-docs-wrapper<?= count($legalNav) <= 1 ? ' zp-legal-single' : '' ?>">
        <?php if (count($legalNav) > 1): ?>
            <aside class="zp-docs-card zp-docs-sidebar" aria-label="<?= h(getTxt('legal_title')) ?>">
                <div class="<?= HEADER_CLASS ?> zp-docs-card-header"><?= h(getTxt('legal_title')) ?></div>
                <div class="zp-docs-sidebar-body">
                    <ul class="zp-docs-nav">
                        <?php foreach ($legalNav as $typeKey => $typeLabel): ?>
                            <?php $isActive = (!$notFound && $activeType === $typeKey); ?>
                            <li>
                                <a class="zp-docs-link<?= $isActive ? ' active' : '' ?>"
                                   href="<?= h(HTML_PATH . 'legal.php?type=' . rawurlencode($typeKey)) ?>"<?= $isActive ? ' aria-current="page"' : '' ?>>
                                    <span class="zp-menu-label"><?= h($typeLabel) ?></span>
                                    <?php if ($isActive): ?>
                                        <i class="fas fa-check zp-menu-check" aria-hidden="true"></i>
                                    <?php endif; ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </aside>
        <?php endif; ?>

        <main class="zp-docs-card zp-docs-content-card">
            <div class="<?= HEADER_CLASS ?> zp-docs-card-header">
                <?= h($pageHeading) ?>
            </div>
            <div class="zp-docs-content">
                <?php if ($notFound): ?>
                    <div class="zp-docs-alert">
                        <?= h(getTxt('legal_not_found')) ?>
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
