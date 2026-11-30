<?php

declare(strict_types=1);

/**
 * Reusable status badge partial rendered via Gfh\Core\View\View.
 *
 * @var string $kind   'stock' | 'stock_short' | 'po' | 'order'
 * @var string $status Status key
 */
echo match ($kind) {
    'stock' => match ($status) {
        'out' => '<span class="badge badge-out">Out of Stock</span>',
        'critical' => '<span class="badge badge-red">Critical</span>',
        'low' => '<span class="badge badge-amber">Low stock</span>',
        'near' => '<span class="badge badge-amber">Near-Expiry</span>',
        default => '<span class="badge badge-slate">OK</span>',
    },
    'stock_short' => match ($status) {
        'out' => '<span class="badge badge-out">Out</span>',
        'critical' => '<span class="badge badge-red">Critical</span>',
        'low' => '<span class="badge badge-amber">Low</span>',
        'near' => '<span class="badge badge-amber">Near-Expiry</span>',
        default => '<span class="badge badge-slate">OK</span>',
    },
    'po' => match ($status) {
        'draft' => '<span class="badge badge-slate">Draft</span>',
        'sent' => '<span class="badge badge-blue">Sent</span>',
        'partial' => '<span class="badge badge-amber">Partially received</span>',
        'received' => '<span class="badge badge-slate">Received</span>',
        default => '<span class="badge badge-slate">Cancelled</span>',
    },
    default => '<span class="badge badge-slate">' . $this->e(ucfirst($status)) . '</span>',
};
