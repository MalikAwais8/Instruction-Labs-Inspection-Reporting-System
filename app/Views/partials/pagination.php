<?php
/**
 * Shared pagination control.
 *
 * @var \App\Support\Paginator $paginator
 * @var string $baseUrl
 * @var string $label
 * @var string $queryKey
 */
?>
<?php if ($paginator->hasPages()): ?>
    <nav class="mt-3" aria-label="<?= e($label) ?>">
        <ul class="pagination pagination-sm mb-0 flex-wrap">
            <?php foreach ($paginator->links($baseUrl, $queryKey) as $link): ?>
                <?php if ($link['disabled']): ?>
                    <li class="page-item disabled"><span class="page-link"><?= e($link['label']) ?></span></li>
                <?php else: ?>
                    <li class="page-item <?= $link['active'] ? 'active' : '' ?>">
                        <a class="page-link" href="<?= e($link['url']) ?>"<?= $link['active'] ? ' aria-current="page"' : '' ?>><?= e($link['label']) ?></a>
                    </li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ul>
    </nav>
<?php endif; ?>
