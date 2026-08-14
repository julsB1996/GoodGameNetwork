<?php

/** @var string $pageTitle */

/** @var string $navSection 'admin'|'tech'|'customer'|'guest' */

$navSection = $navSection ?? 'guest';

$u = current_user();

$config = require dirname(__DIR__) . '/config/config.php';

$app = $config['app_name'];

$headerLogoUrl = company_logo_url();

$headerAvatarUrl = $u ? user_avatar_url($u['profile_photo'] ?? null) : null;

$isLandingPage = $isLandingPage ?? false;

?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title><?= e($pageTitle) ?> — <?= e($app) ?></title>

    <script>
    (function () {
        var theme = localStorage.getItem('theme') || 'dark';
        document.documentElement.setAttribute('data-theme', theme);
    })();
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="<?= e(url('assets/css/app.css?v=8')) ?>">

</head>

<body class="nav-<?= e($navSection) ?><?= $isLandingPage ? ' page-landing' : '' ?>">

    <header class="site-header">

        <div class="header-inner">

            <div class="header-top">

                <div class="header-top-spacer">
                    <?php if (!$u && $navSection === 'guest'): ?>
                    <nav class="guest-nav" aria-label="Public">
                        <a href="<?= e(url('index.php')) ?>">Plans</a>
                        <a href="<?= e(url('request_installation.php')) ?>">Request install</a>
                    </nav>
                    <?php endif; ?>
                </div>

                <div class="header-brand-center">
                    <?php if ($navSection === 'guest'): ?>
                    <a class="brand brand-centered" href="<?= e(url('index.php')) ?>">
                        <?php if ($headerLogoUrl): ?>
                            <img src="<?= e($headerLogoUrl) ?>" alt="" class="brand-logo">
                        <?php endif; ?>
                        <span><?= e($app) ?></span>
                    </a>
                    <?php elseif (!$isLandingPage): ?>
                    <a class="brand brand-centered" href="<?= e(
                        $navSection === 'admin' ? url('admin/dashboard.php')
                        : ($navSection === 'tech' ? url('tech/dashboard.php')
                        : ($navSection === 'customer' ? url('customer/dashboard.php') : url('index.php')))
                    ) ?>">
                        <?php if ($headerLogoUrl): ?>
                            <img src="<?= e($headerLogoUrl) ?>" alt="" class="brand-logo">
                        <?php endif; ?>
                        <span><?= e($app) ?></span>
                    </a>
                    <?php endif; ?>
                </div>

                <div class="header-top-actions">
                    <?php if (!$u): ?>
                    <a class="btn btn-ghost btn-sm" href="<?= e(url('login.php')) ?>">Log in</a>
                    <?php endif; ?>

                    <?php if ($u): ?>
                    <div class="user-bar">
                        <a href="<?= e(url('profile.php')) ?>" class="user-profile-link" title="My profile">
                            <img src="<?= e($headerAvatarUrl) ?>" alt="" class="profile-avatar-sm">
                            <span class="user-name"><?= e($u['full_name']) ?></span>
                        </a>
                        <span class="badge role-<?= e($u['role']) ?>"><?= e($u['role']) ?></span>
                        <a class="btn btn-ghost btn-sm" href="<?= e(url('profile.php')) ?>">Profile</a>
                        <a class="btn btn-ghost btn-sm" href="<?= e(url('logout.php')) ?>">Log out</a>
                    </div>
                    <?php endif; ?>

                    <button type="button" class="theme-toggle" id="theme-toggle" aria-label="Switch color theme" title="Switch color theme">
                        <span class="theme-toggle-icon" aria-hidden="true">☀</span>
                    </button>
                </div>

            </div>

            <?php if ($u): ?>
            <nav class="main-nav">

                <?php if ($navSection === 'admin'): ?>

                    <a href="<?= e(url('admin/dashboard.php')) ?>" class="<?= ($active ?? '') === 'dash' ? 'active' : '' ?>">Dashboard</a>

                    <a href="<?= e(url('admin/job_form.php')) ?>" class="<?= ($active ?? '') === 'job_create' ? 'active' : '' ?>">Create job</a>

                    <a href="<?= e(url('admin/jobs.php')) ?>" class="<?= ($active ?? '') === 'jobs' ? 'active' : '' ?>">Job history</a>

                    <a href="<?= e(url('admin/users.php')) ?>" class="<?= ($active ?? '') === 'users' ? 'active' : '' ?>">Technicians</a>

                    <a href="<?= e(url('admin/customers.php')) ?>" class="<?= ($active ?? '') === 'customers' ? 'active' : '' ?>">Customers</a>

                    <a href="<?= e(url('admin/inventory.php')) ?>" class="<?= ($active ?? '') === 'inventory' ? 'active' : '' ?>">Inventory</a>

                    <a href="<?= e(url('admin/billing.php')) ?>" class="<?= ($active ?? '') === 'billing' ? 'active' : '' ?>">Payments</a>

                    <a href="<?= e(url('admin/settings.php')) ?>" class="<?= ($active ?? '') === 'settings' ? 'active' : '' ?>">Settings</a>

                <?php elseif ($navSection === 'customer'): ?>

                    <a href="<?= e(url('customer/dashboard.php')) ?>" class="<?= ($active ?? '') === 'dash' ? 'active' : '' ?>">My tickets</a>

                    <a href="<?= e(url('customer/request.php')) ?>" class="<?= ($active ?? '') === 'request' ? 'active' : '' ?>">Request repair</a>

                <?php elseif ($navSection === 'tech'): ?>

                    <a href="<?= e(url('tech/dashboard.php')) ?>" class="<?= ($active ?? '') === 'dash' ? 'active' : '' ?>">Dashboard</a>

                    <a href="<?= e(url('tech/jobs.php')) ?>" class="<?= ($active ?? '') === 'jobs' ? 'active' : '' ?>">My jobs</a>

                    <a href="<?= e(url('tech/inventory.php')) ?>" class="<?= ($active ?? '') === 'inventory' ? 'active' : '' ?>">Inventory</a>

                <?php endif; ?>

            </nav>
            <?php endif; ?>

        </div>

    </header>

    <main class="main-content">

