<?php
/**
 * @var int $status
 * @var string|array $required
 * @var string $message
 */
$message = trim((string) ($message ?? ''));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Access denied</title>
    <link rel="icon" type="image/x-icon" href="<?= e(asset('assets/img/favicon.ico')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/vendor/bootstrap/css/bootstrap.min.css')) ?>">
</head>
<body class="bg-body-tertiary">
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <div class="card shadow-sm">
                <div class="card-body text-center py-5">
                    <p class="display-6 mb-1">403</p>
                    <h1 class="h5 mb-3">Access denied</h1>
                    <p class="text-secondary">
                        <?= $message !== '' ? e($message) : 'Your account does not hold the permission required for this page.' ?>
                    </p>
                    <?php if (!empty($required)): ?>
                        <p class="small text-secondary">
                            Required:
                            <?php foreach ((array) $required as $code): ?>
                                <code><?= e((string) $code) ?></code>
                            <?php endforeach; ?>
                        </p>
                    <?php endif; ?>
                    <p class="small text-secondary">
                        If you need access, ask the system owner to delegate the permission to your account.
                    </p>
                    <a href="<?= e(route('dashboard.index')) ?>" class="btn btn-outline-secondary btn-sm mt-2">Back to the dashboard</a>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
