<?php
// views/shared/layout_top.php
// Expects: $pageName (string). Optional: $pageIntro (string), $pageActions (html), $bodyClass (string).
$sessionUser = UserFactory::createFromSession();         // FACTORY: the object decides what the sidebar shows
$role        = $sessionUser ? $sessionUser->getRole() : 'voter';
$sessionData = $_SESSION['user_data'] ?? [];
$displayName = $sessionData['full_name'] ?? $sessionData['username'] ?? 'Account';
$script      = basename($_SERVER['SCRIPT_NAME'] ?? '');
$dir         = basename(dirname($_SERVER['SCRIPT_NAME'] ?? ''));
$currentPath = $dir . '/' . $script;
$nav         = $sessionUser ? $sessionUser->getNavigation() : [];
$electionStatus = (new ElectionStateModel())->getStatus();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0f2a22">
    <title><?= e($pageName ?? 'Overview') ?> | <?= e(ELECTION_SHORT) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600&family=Schibsted+Grotesk:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
</head>
<body class="<?= e($bodyClass ?? '') ?>">
<a class="skip-link" href="#main">Skip to content</a>
<div class="app">
    <div class="scrim" data-nav-close></div>
    <aside class="sidebar" id="sidebar" aria-label="Main navigation">
        <div class="brand">
            <span class="brand-mark" aria-hidden="true"><span class="brand-disc"></span></span>
            <div>
                <div class="brand-title">Election Commission</div>
                <div class="brand-sub"><?= e($sessionUser ? $sessionUser->getLabel() : '') ?> portal</div>
            </div>
            <button class="icon-btn sidebar-close" type="button" data-nav-close aria-label="Close menu"><?= icon('x') ?></button>
        </div>

        <nav class="nav">
            <?php $lastGroup = null; foreach ($nav as $item):
                $group = $item['group'] ?? null;
                if ($group !== $lastGroup && $group !== null): ?>
                    <div class="nav-group"><?= e($group) ?></div>
                <?php endif; $lastGroup = $group;
                $active = ($item['path'] === $currentPath); ?>
                <a href="<?= url($item['path']) ?>" class="nav-link<?= $active ? ' is-active' : '' ?>"<?= $active ? ' aria-current="page"' : '' ?>>
                    <?= icon($item['icon']) ?><span><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-foot">
            <div class="sidebar-status">
                <span class="dot dot-<?= e(ElectionStateModel::tone($electionStatus)) ?>"></span>
                <?= e(ElectionStateModel::label($electionStatus)) ?>
            </div>
            <a href="<?= url('logout.php') ?>" class="nav-link nav-logout"><?= icon('logout') ?><span>Sign out</span></a>
        </div>
    </aside>

    <div class="main">
        <header class="topbar">
            <button class="icon-btn menu-btn" type="button" data-nav-open aria-label="Open menu" aria-controls="sidebar"><?= icon('menu') ?></button>
            <div class="topbar-title"><?= e($pageName ?? '') ?></div>
            <div class="topbar-user">
                <span class="user-chip">
                    <span class="avatar avatar-sm"><?= e(initials($displayName)) ?></span>
                    <span class="user-chip-text">
                        <span class="user-chip-name"><?= e($displayName) ?></span>
                        <span class="user-chip-role"><?= e($sessionUser ? $sessionUser->getLabel() : '') ?></span>
                    </span>
                </span>
            </div>
        </header>

        <main id="main" class="content">
            <?php foreach (take_flashes() as $f):
                $tone = ['success' => 'success', 'error' => 'danger', 'warning' => 'warning'][$f['type']] ?? 'info';
                $ic   = ['success' => 'check-circle', 'danger' => 'x-circle', 'warning' => 'alert', 'info' => 'info'][$tone]; ?>
                <div class="alert alert-<?= $tone ?>" role="<?= $tone === 'danger' ? 'alert' : 'status' ?>" data-auto-dismiss>
                    <?= icon($ic) ?><div><?= e($f['message']) ?></div>
                </div>
            <?php endforeach; ?>

            <?php if (!empty($pageName) && empty($hidePageHeader)): ?>
            <div class="page-head">
                <div>
                    <h1><?= e($pageName) ?></h1>
                    <?php if (!empty($pageIntro)): ?><p class="page-intro"><?= e($pageIntro) ?></p><?php endif; ?>
                </div>
                <?php if (!empty($pageActions)): ?><div class="page-actions"><?= $pageActions ?></div><?php endif; ?>
            </div>
            <?php endif; ?>
