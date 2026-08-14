    </main>
    <footer class="site-footer<?= ($navSection ?? '') === 'guest' && !current_user() ? ' site-footer-guest' : '' ?>">
        <?php if (($navSection ?? '') === 'guest' && !current_user()): ?>
        <div class="footer-inner">
            <div class="footer-brand">
                <strong><?= e($config['app_name'] ?? 'Application') ?></strong>
                <p>Reliable fiber internet for homes and businesses.</p>
            </div>
            <div class="footer-links">
                <h3>Get started</h3>
                <a href="<?= e(url('index.php')) ?>">View plans</a>
                <a href="<?= e(url('request_installation.php')) ?>">Request installation</a>
                <a href="<?= e(url('login.php')) ?>">Subscriber login</a>
            </div>
            <div class="footer-links">
                <h3>Account</h3>
                <a href="<?= e(url('register.php')) ?>">Register with invitation</a>
                <a href="<?= e(url('login.php')) ?>">Staff login</a>
            </div>
        </div>
        <?php endif; ?>
        <p class="footer-copy">&copy; <?= e(date('Y')) ?> <?= e($config['app_name'] ?? 'Application') ?>. All rights reserved.</p>
    </footer>
    <script src="<?= e(url('assets/js/app.js')) ?>" defer></script>
</body>
</html>
