<?php
/**
 * @var string $message
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Security token expired</title>
    <link rel="icon" type="image/x-icon" href="<?= e(asset('assets/img/favicon.ico')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/vendor/bootstrap/css/bootstrap.min.css')) ?>">
</head>
<body class="bg-body-tertiary">
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <div class="card shadow-sm">
                <div class="card-body text-center py-5">
                    <p class="display-6 mb-1">419</p>
                    <h1 class="h5 mb-3">Session expired</h1>
                    <p class="text-secondary"><?= e($message) ?></p>
                    <p class="small text-secondary">Reload the page you came from and submit the form again.</p>
                    <a href="<?= e(route('home')) ?>" class="btn btn-outline-secondary btn-sm mt-2">Return to the start page</a>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
