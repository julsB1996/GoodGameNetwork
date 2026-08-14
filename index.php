<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect_after_login();
}

$pdo = db();
ensure_profile_schema($pdo);

$config = require __DIR__ . '/config/config.php';
$appName = (string) $config['app_name'];
$logoUrl = company_logo_url();
$contactPhone = company_contact_phone($pdo);
$facebookUrl = company_facebook_url($pdo);
$phoneTel = company_phone_tel($contactPhone);
$plans = service_plan_catalog();
$installFormUrl = url('request_installation.php');
$flash = flash_get('ok');

$pageTitle = 'Internet plans';
$navSection = 'guest';
$isLandingPage = true;
require __DIR__ . '/includes/header.php';
?>
<div class="landing-page">
    <section class="landing-hero-panel">
        <div class="landing-hero-inner">
            <?php if ($logoUrl): ?>
                <img src="<?= e($logoUrl) ?>" alt="<?= e($appName) ?>" class="landing-hero-logo">
            <?php endif; ?>
            <p class="landing-eyebrow">Fiber internet provider</p>
            <h1 class="landing-hero-title"><?= e($appName) ?></h1>
            <p class="landing-hero-lead">Fast, reliable connectivity for your home or business. Choose a plan, submit your installation request, and our team will take care of the rest.</p>
            <div class="landing-hero-actions">
                <a class="btn btn-primary btn-lg" href="<?= e($installFormUrl) ?>">Request installation</a>
                <a class="btn btn-ghost btn-lg" href="<?= e(url('login.php')) ?>">Subscriber login</a>
            </div>
        </div>
    </section>

    <?php if ($flash): ?>
        <div class="alert alert-success landing-flash"><?= e($flash) ?></div>
    <?php endif; ?>

    <section class="landing-section landing-features">
        <div class="feature-grid">
            <article class="feature-card">
                <span class="feature-icon" aria-hidden="true">⚡</span>
                <h3>High-speed fiber</h3>
                <p>Plans from 50 Mbps up to 500 Mbps for streaming, gaming, and work from home.</p>
            </article>
            <article class="feature-card">
                <span class="feature-icon" aria-hidden="true">📱</span>
                <h3>Easy GCash billing</h3>
                <p>Subscribers pay monthly dues online and upload proof through the customer portal.</p>
            </article>
            <article class="feature-card">
                <span class="feature-icon" aria-hidden="true">🛠</span>
                <h3>Local support</h3>
                <p>Request repairs online once installed. Technicians are dispatched by our admin team.</p>
            </article>
        </div>
    </section>

    <section class="landing-section landing-plans-section" id="plans">
        <div class="section-heading">
            <h2>Internet plans</h2>
            <p>Select the speed that fits your household or business. Prices shown per month.</p>
        </div>
        <div class="plan-grid" id="plan-grid">
            <?php foreach ($plans as $mbps => $price): ?>
                <button type="button" class="plan-card" data-plan="<?= (int) $mbps ?>" data-price="<?= e((string) $price) ?>">
                    <span class="plan-badge">Fiber</span>
                    <span class="plan-speed"><?= e(format_service_plan((int) $mbps)) ?></span>
                    <span class="plan-price"><?= e(format_money((float) $price)) ?></span>
                    <span class="plan-period">per month</span>
                </button>
            <?php endforeach; ?>
        </div>
        <div class="landing-plan-actions">
            <p class="plan-selected-note" id="plan-selected-note" hidden></p>
            <a class="btn btn-primary btn-lg" id="plan-request-btn" href="<?= e($installFormUrl) ?>">Request installation</a>
        </div>
    </section>

    <section class="landing-section">
        <div class="section-heading">
            <h2>How it works</h2>
        </div>
        <ol class="steps-list">
            <li><strong>Choose a plan</strong> — Pick the speed and monthly price that works for you.</li>
            <li><strong>Submit your request</strong> — Fill in your contact details and preferred install date.</li>
            <li><strong>We install & activate</strong> — A technician completes setup and your account is created.</li>
            <li><strong>Manage online</strong> — Pay via GCash and request repairs from your subscriber dashboard.</li>
        </ol>
    </section>

    <section class="landing-section">
        <div class="card landing-contact-card">
            <div class="section-heading section-heading-left">
                <h2>Need help?</h2>
                <p>Reach our team directly if you prefer phone or social media.</p>
            </div>
            <ul class="landing-contact-list">
                <?php if ($contactPhone !== ''): ?>
                    <li>
                        <strong>Call / text</strong>
                        <a href="tel:<?= e($phoneTel) ?>"><?= e($contactPhone) ?></a>
                    </li>
                <?php endif; ?>
                <?php if ($facebookUrl !== ''): ?>
                    <li>
                        <strong>Facebook</strong>
                        <a href="<?= e($facebookUrl) ?>" target="_blank" rel="noopener noreferrer">Official <?= e($appName) ?> page</a>
                    </li>
                <?php endif; ?>
            </ul>
            <?php if ($contactPhone === '' && $facebookUrl === ''): ?>
                <p class="muted-inline">Contact details will be posted soon.</p>
            <?php endif; ?>
        </div>
    </section>
</div>
<script>
(function () {
  var grid = document.getElementById('plan-grid');
  var note = document.getElementById('plan-selected-note');
  var requestBtn = document.getElementById('plan-request-btn');
  var formBase = <?= json_encode($installFormUrl, JSON_THROW_ON_ERROR) ?>;
  if (!grid || !note || !requestBtn) return;

  function formatMoney(amount) {
    return '₱' + Number(amount).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  grid.addEventListener('click', function (event) {
    var card = event.target.closest('.plan-card');
    if (!card) return;
    grid.querySelectorAll('.plan-card').forEach(function (el) {
      el.classList.toggle('is-selected', el === card);
    });
    var mbps = card.getAttribute('data-plan');
    var price = card.getAttribute('data-price');
    note.hidden = false;
    note.textContent = 'Selected: ' + mbps + ' Mbps (' + formatMoney(price) + '/month)';
    requestBtn.href = formBase + (formBase.indexOf('?') >= 0 ? '&' : '?') + 'plan=' + encodeURIComponent(mbps);
    requestBtn.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  });
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
